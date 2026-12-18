<?php

namespace App\Http\Requests;

use App\Models\Message;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isang message galing resident o admin. Ang role ng route at ang MessageThreads ang nagdedesisyon kung sino ang
 * puwedeng mag-message saan.
 */
class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:'.Message::BODY_LENGTH]];
    }

    public function messages(): array
    {
        return ['body.required' => 'Write a message first.',
            'body.max' => 'A message can have at most '.number_format(Message::BODY_LENGTH).' characters.'];
    }

    /** Dalawang character ang line break galing browser; isa lang ang bilang, gaya ng counter sa page. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim(str_replace(["\r\n", "\r"], "\n", $this->input('body')))]);
        }
    }
}
