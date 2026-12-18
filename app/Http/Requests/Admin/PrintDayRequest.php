<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** Validation ng araw sa Print today. */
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

    /** Napiling araw sa Manila time; ngayon kapag walang napili. */
    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('date') ?? now('Asia/Manila')->toDateString(), 'Asia/Manila');
    }
}
