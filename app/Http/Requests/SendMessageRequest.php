<?php

namespace App\Http\Requests;

use App\Models\Message;
use Illuminate\Foundation\Http\FormRequest;

/** One message from a resident or an admin. Who may write where is decided by the route role and MessageThreads. */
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

    /** Browsers send line breaks as two characters; count them as one, like the counter on the page. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim(str_replace(["\r\n", "\r"], "\n", $this->input('body')))]);
        }
    }
}
