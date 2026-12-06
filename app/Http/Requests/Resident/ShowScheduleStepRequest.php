<?php

namespace App\Http\Requests\Resident;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The schedule step's query: `month=YYYY-MM` and `date=YYYY-MM-DD`. A wrong value is ignored (no error page);
 * ResidentSchedulePicker keeps the month inside the bookable range and the date inside the month.
 */
class ShowScheduleStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [];
    }

    public function month(): ?string
    {
        $value = $this->query('month');

        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : null;
    }

    public function day(): ?string
    {
        $value = $this->query('date');
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }
}
