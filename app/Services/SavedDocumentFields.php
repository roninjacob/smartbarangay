<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\ReservationDocumentAnswer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The details saved with one request that may be corrected: the resident's information and the answers its certificate
 * uses. They are checked with the rules saved with the request, so a later change of the layout never matters here.
 * Dates, officials and the age are filled in by the system.
 */
class SavedDocumentFields
{
    private const NAME = 'resident_name';

    private const BIRTHDATE = 'resident_birthdate';

    private const AGE = 'resident_age';

    public function __construct(private readonly ReservationDocumentInformation $information, private readonly DocumentSystemFields $system) {}

    /** @return Collection<string, array{key: string, name: string, label: string, type: string, required: bool, system: bool, rules: array<string, mixed>, options: list<string>, value: ?string}> */
    public function for(Reservation $reservation): Collection
    {
        $reservation->loadMissing('documentAnswers');
        $saved = $reservation->resident_snapshot ?? [];
        $fields = collect();
        // The full name is the name of the request everywhere, also when the certificate prints only its parts.
        $fields[self::NAME] = $this->field(self::NAME, self::NAME, 'Full Name', 'text', true, true, $saved[self::NAME] ?? null);
        foreach ($reservation->documentAnswers->sortBy([['field_snapshot.sort_order', 'asc'], ['id', 'asc']]) as $answer) {
            $field = $answer->field_snapshot;
            $name = (string) ($field['name'] ?? '');
            $required = (bool) ($field['required'] ?? false);
            if (($field['source'] ?? null) !== 'system') {
                $fields['answer_'.$answer->id] = $this->field('answer_'.$answer->id, $name, (string) ($field['label'] ?? 'Answer'), (string) ($field['type'] ?? 'text'),
                    $required, false, $answer->answer, $field['validation_rules'] ?? [], $field['options'] ?? []);
            } elseif ($name === self::AGE || $name === self::BIRTHDATE) {
                // The age always follows the date of birth, so it is never typed.
                $fields[self::BIRTHDATE] = $this->field(self::BIRTHDATE, self::BIRTHDATE, 'Date of Birth', 'date',
                    $required || ($fields[self::BIRTHDATE]['required'] ?? false), true, $saved[self::BIRTHDATE] ?? null);
            } elseif (str_starts_with($name, 'resident_')) {
                $fields[$name] = $this->field($name, $name, (string) ($field['label'] ?? $name), 'text', $required || $name === self::NAME, true,
                    $saved[$name] ?? null, $field['validation_rules'] ?? []);
            }
        }

        return $fields;
    }

    /** What the resident's profile says now, for the fields that come from the profile. @return array<string, ?string> */
    public function profileValues(Reservation $reservation, User $resident): array
    {
        $profile = $this->information->profile($resident);

        return $this->for($reservation)->where('system', true)->map(fn (array $field) => $this->clean($profile[$field['name']] ?? null))->all();
    }

    /**
     * Checks the typed values with the saved rules. Unknown fields are refused.
     *
     * @return array<string, ?string>
     */
    public function validate(Reservation $reservation, mixed $input): array
    {
        $fields = $this->for($reservation);
        if (! is_array($input) || array_diff(array_map('strval', array_keys($input)), $fields->keys()->all()) !== []) {
            throw ValidationException::withMessages(['details' => 'Use only the fields shown.']);
        }
        $rules = [];
        $values = [];
        foreach ($fields as $key => $field) {
            $values[$key] = is_scalar($input[$key] ?? null) ? $this->clean($input[$key]) : ($input[$key] ?? null);
            $rules['details.'.$key] = ['bail', $field['required'] ? 'required' : 'nullable', ...match ($field['type']) {
                'number' => ['numeric', 'between:'.($field['rules']['min'] ?? -1000000000).','.($field['rules']['max'] ?? 1000000000)],
                'date' => ['string', 'date_format:Y-m-d', ...($key === self::BIRTHDATE ? ['before_or_equal:today'] : [])],
                'dropdown' => ['string', 'max:100', Rule::in($field['options'])],
                default => ['string', 'max:'.($field['rules']['max_length'] ?? 1000)],
            }];
        }

        return Validator::make(['details' => $values], $rules, [], $fields->mapWithKeys(fn (array $field, string $key) => ['details.'.$key => $field['label']])->all())
            ->validate()['details'];
    }

    /**
     * Saves the values that are different, inside the caller's transaction.
     *
     * @param  array<string, ?string>  $values
     * @return array{old: array<string, ?string>, new: array<string, ?string>} by field label; empty when nothing changed
     */
    public function apply(Reservation $reservation, array $values): array
    {
        $changed = $this->for($reservation)->filter(fn (array $field, string $key) => array_key_exists($key, $values) && $values[$key] !== $field['value']);
        $snapshot = $reservation->resident_snapshot ?? [];
        foreach ($changed as $key => $field) {
            if ($field['system']) {
                $snapshot[$field['name']] = $values[$key];
                $this->answersNamed($reservation, $field['name'])->each(fn (ReservationDocumentAnswer $answer) => $answer->update(['answer' => $values[$key]]));
            } else {
                $reservation->documentAnswers->firstWhere('id', (int) substr($key, strlen('answer_')))->update(['answer' => $values[$key]]);
            }
        }
        if ($changed->has(self::BIRTHDATE)) {
            $age = $this->system->age($values[self::BIRTHDATE], $snapshot['resident_age_reference_date'] ?? now('Asia/Manila')->toDateString());
            $snapshot[self::AGE] = $age;
            $this->answersNamed($reservation, self::AGE)->each(fn (ReservationDocumentAnswer $answer) => $answer->update(['answer' => $age === null ? null : (string) $age]));
        }
        if ($changed->contains('system', true)) {
            $reservation->forceFill(['resident_snapshot' => $snapshot])->save();
        }

        return ['old' => $changed->mapWithKeys(fn (array $field) => [$field['label'] => $field['value']])->all(),
            'new' => $changed->mapWithKeys(fn (array $field, string $key) => [$field['label'] => $values[$key]])->all()];
    }

    /** Changes whenever the saved details, files, certificate or status do, so an older form cannot overwrite a newer one. */
    public function version(Reservation $reservation): string
    {
        return hash('sha256', json_encode([$reservation->status->value, $reservation->resident_snapshot,
            $reservation->documentAnswers()->orderBy('id')->pluck('answer', 'id'), $reservation->attachments()->orderBy('id')->pluck('id'),
            $reservation->document()->value('id')]));
    }

    private function answersNamed(Reservation $reservation, string $name): Collection
    {
        return $reservation->documentAnswers->filter(fn (ReservationDocumentAnswer $answer) => ($answer->field_snapshot['source'] ?? null) === 'system'
            && ($answer->field_snapshot['name'] ?? null) === $name);
    }

    private function field(string $key, string $name, string $label, string $type, bool $required, bool $system, mixed $value, ?array $rules = [], ?array $options = []): array
    {
        return ['key' => $key, 'name' => $name, 'label' => $label, 'type' => $type, 'required' => $required, 'system' => $system,
            'rules' => $rules ?? [], 'options' => $options ?? [], 'value' => $this->clean($value)];
    }

    private function clean(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
