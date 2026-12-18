<?php

namespace App\Http\Requests\Resident;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query ng schedule step: `month=YYYY-MM` at `date=YYYY-MM-DD`. Hindi pinapansin ang maling value (walang error page);
 * ang ResidentSchedulePicker ang nagpapanatili ng buwan sa loob ng range at ng petsa sa loob ng buwan.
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
