<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Support\SearchTerm;
use Illuminate\Foundation\Http\FormRequest;

/** Top-bar search text: trimmed, spaces collapsed, at most 100 characters. Shorter than 2 means "no search". */
class SearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['q' => SearchTerm::clean($this->input('q'))]);
    }

    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:'.SearchTerm::MAX_LENGTH]];
    }

    public function term(): string
    {
        return (string) $this->validated('q', '');
    }
}
