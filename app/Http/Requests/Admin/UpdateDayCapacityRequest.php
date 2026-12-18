<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Day panel: "Change capacity for this day" (isang number bawat session). Sa service chine-check, habang naka-lock,
 * kung hindi bababa sa naka-book.
 */
class UpdateDayCapacityRequest extends FormRequest
{
    protected $errorBag = 'dayCapacity';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'capacities' => ['required', 'array', 'min:1', 'max:48'],
            'capacities.*' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->day()->lt(CarbonImmutable::now('Asia/Manila')->startOfDay())) {
                $validator->errors()->add('capacities', 'Past days are view-only.');
            }
            foreach (array_keys((array) $this->input('capacities', [])) as $key) {
                if (! ctype_digit((string) $key)) {
                    $validator->errors()->add('capacities', 'Choose sessions from this day.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['capacities.*.min' => 'Capacity must be at least 1.', 'capacities.*.integer' => 'Enter a whole number.'];
    }

    /** Petsa galing sa route; 404 kapag imposibleng petsa (halimbawa 2027-02-30). */
    public function day(): CarbonImmutable
    {
        $value = (string) $this->route('date');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Manila');
        abort_unless($date && $date->format('Y-m-d') === $value, 404);

        return $date;
    }

    /** @return array<int, int> schedule id => capacity */
    public function capacities(): array
    {
        return collect($this->validated('capacities'))->mapWithKeys(fn ($capacity, $id) => [(int) $id => (int) $capacity])->all();
    }
}
