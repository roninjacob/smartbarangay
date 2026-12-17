<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class PrintDayRequest extends FormRequest
{
    protected $redirectRoute = 'admin.print-queue.index';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['date' => ['nullable', 'date_format:Y-m-d']];
    }

    /** The chosen day in Philippine time; today when none was chosen. */
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('date') ?? now('Asia/Manila')->toDateString(), 'Asia/Manila');
    }
}
