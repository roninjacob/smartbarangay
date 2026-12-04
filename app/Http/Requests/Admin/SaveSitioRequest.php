<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\Sitio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveSitioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Sitio::normalizeName($this->input('name'))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            // Renaming updates residents' addresses, so it is confirmed; adding is not.
            ...($this->route('sitio') ? ['confirm_rename' => ['required', 'accepted']] : []),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('name')) {
                return;
            }
            // Unique regardless of letter case (the database index is case-sensitive on some engines).
            $current = $this->route('sitio');
            $taken = Sitio::whereRaw('LOWER(name) = ?', [mb_strtolower($this->input('name'))])
                ->when($current, fn ($query) => $query->whereKeyNot($current instanceof Sitio ? $current->id : $current))->exists();
            if ($taken) {
                $validator->errors()->add('name', 'A sitio with this name already exists.');
            }
        }];
    }
}
