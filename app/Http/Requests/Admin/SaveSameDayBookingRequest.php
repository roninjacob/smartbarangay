<?php

namespace App\Http\Requests\Admin;

use App\Enums\SameDayBookingRule;
use App\Enums\UserRole;
use App\Services\OfficeHoursSessions;
use App\Support\SameDayBooking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Same-day booking card: kailan hihinto ang booking ng session ngayong araw. */
class SaveSameDayBookingRequest extends FormRequest
{
    protected $errorBag = 'sameDay';

    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'same_day_rule' => ['bail', 'required', 'string', Rule::enum(SameDayBookingRule::class)],
            'same_day_minutes' => ['bail', 'nullable', 'required_unless:same_day_rule,'.SameDayBookingRule::SessionStart->value,
                'integer', 'min:'.$this->minimum(), 'max:'.SameDayBooking::MAX_MINUTES],
        ];
    }

    public function messages(): array
    {
        return [
            'same_day_rule.*' => 'Choose when booking for today closes.',
            'same_day_minutes.required_unless' => 'Enter how many minutes before.',
            'same_day_minutes.*' => 'Enter whole minutes from '.$this->minimum().' to '.SameDayBooking::MAX_MINUTES.' (8 hours).'
                .($this->minimum() > 0 ? ' '.SameDayBooking::MIN_BEFORE_END_NOTE : ''),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->booking()->rule !== SameDayBookingRule::BeforeEnd) {
                return;
            }
            foreach (app(OfficeHoursSessions::class)->offeredSessions() as $session) {
                if ($this->booking()->minutes > $session['length']) {
                    $validator->errors()->add('same_day_minutes', 'The '.$session['name'].' session is only '.SameDayBooking::duration($session['length'])
                        .' long. '.($session['length'] < SameDayBooking::MIN_BEFORE_END ? 'Choose "' : 'Enter '.$session['length'].' minutes or less, or choose "')
                        .SameDayBookingRule::BeforeStart->label().'".');

                    return;
                }
            }
        }];
    }

    private function minimum(): int
    {
        $rule = $this->input('same_day_rule');

        return SameDayBooking::minMinutes((is_string($rule) ? SameDayBookingRule::tryFrom($rule) : null) ?? SameDayBookingRule::SessionStart);
    }

    public function booking(): SameDayBooking
    {
        return new SameDayBooking(SameDayBookingRule::from($this->input('same_day_rule')), $this->integer('same_day_minutes'));
    }
}
