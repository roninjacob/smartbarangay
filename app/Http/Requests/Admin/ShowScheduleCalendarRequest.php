<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\ScheduleCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query ng calendar: kapag mali o sobrang layo ang buwan, ngayong buwan ang gagamitin at hindi papansinin ang petsa sa
 * labas nito (walang error page).
 */
class ShowScheduleCalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [];
    }

    public function month(CarbonImmutable $today): CarbonImmutable
    {
        $current = $today->startOfMonth();
        $value = $this->query('month');
        if (! is_string($value) || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $parts)) {
            return $current;
        }
        $month = CarbonImmutable::create((int) $parts[1], (int) $parts[2], 1, 0, 0, 0, 'Asia/Manila');

        return app(ScheduleCalendar::class)->withinRange($month, $today) ? $month : $current;
    }

    /** Napiling petsa sa loob ng ipinapakitang buwan; kung wala, ngayon kapag nasa buwan na iyon. */
    public function selectedDate(CarbonImmutable $month, CarbonImmutable $today): ?CarbonImmutable
    {
        $value = $this->query('date');
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Manila');
            if ($date && $date->format('Y-m-d') === $value && $date->isSameMonth($month)) {
                return $date;
            }
        }

        return $today->isSameMonth($month) ? $today : null;
    }
}
