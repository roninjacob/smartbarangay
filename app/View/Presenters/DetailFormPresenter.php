<?php

namespace App\View\Presenters;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The fields of "Correct details" (office) and "Correct my request" (resident). Built from SavedDocumentFields; no queries. */
final readonly class DetailFormPresenter
{
    /**
     * @param  Collection<string, array<string, mixed>>  $fields
     * @param  array<string, ?string>  $suggested  values from the resident's profile, by field
     */
    public function __construct(private Collection $fields, private array $suggested = []) {}

    /** Every field as an input. @return list<array<string, mixed>> */
    public function rows(): array
    {
        return $this->fields->map(fn (array $field) => $this->row($field))->values()->all();
    }

    /** The answers the resident typed. */
    public function answers(): array
    {
        return $this->fields->where('system', false)->map(fn (array $field) => $this->row($field))->values()->all();
    }

    /** The details that follow the resident's profile, with what is saved now when that differs. */
    public function profile(): array
    {
        return $this->fields->where('system', true)->map(fn (array $field) => $this->row($field))->values()->all();
    }

    public function profileDiffers(): bool
    {
        return $this->fields->contains(fn (array $field) => array_key_exists($field['key'], $this->suggested) && $this->suggested[$field['key']] !== $field['value']);
    }

    private function row(array $field): array
    {
        $value = array_key_exists($field['key'], $this->suggested) ? $this->suggested[$field['key']] : $field['value'];
        $old = old('details.'.$field['key'], $value);

        return [...$field, 'id' => 'detail-'.$field['key'], 'input' => is_scalar($old) ? (string) $old : '',
            'shown' => $this->shown($field['type'], $value), 'before' => $value !== $field['value'] ? $this->shown($field['type'], $field['value']) : null,
            'max' => $field['rules']['max_length'] ?? 1000, 'from' => $field['rules']['min'] ?? -1000000000, 'to' => $field['rules']['max'] ?? 1000000000];
    }

    private function shown(string $type, ?string $value): string
    {
        return match (true) {
            $value === null => 'Not provided',
            $type === 'date' && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 => CarbonImmutable::parse($value)->format('F j, Y'),
            default => $value,
        };
    }
}
