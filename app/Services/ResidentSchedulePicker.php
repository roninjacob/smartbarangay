<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Models\BarangaySetting;
use App\Models\OfficeHour;
use App\Models\Schedule;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Choose your schedule" step ng resident: month grid at session cards ng isang petsa. Galing sa ScheduleAvailability
 * ang bawat status; inaayos lang dito. Petsa, status, bakante at oras lang ang laman; walang pangalan, request ids o
 * capacity.
 */
class ResidentSchedulePicker
{
    public function __construct(private readonly ScheduleAvailability $availability) {}

    /**
     * Unang buwan (Y-m) sa loob ng range na puwedeng i-book: kasalukuyang buwan hanggang buwan ng huling petsang
     * puwedeng i-book.
     */
    public function month(array $candidates, ?CarbonInterface $now = null): CarbonImmutable
    {
        [$first, $last] = $this->monthRange($now);
        foreach ($candidates as $value) {
            if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $parts)) {
                $month = CarbonImmutable::create((int) $parts[1], (int) $parts[2], 1, 0, 0, 0, 'Asia/Manila');
                if ($month->betweenIncluded($first, $last)) {
                    return $month;
                }
            }
        }

        return $first;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function monthRange(?CarbonInterface $now = null): array
    {
        return [$this->availability->today($now)->startOfMonth(), $this->availability->lastBookableDate($now)->startOfMonth()];
    }

    /**
     * @param  ?string  $date  Y-m-d from the query; ignored outside the month
     * @param  ?Schedule  $chosen  the slot already in the wizard draft
     */
    public function build(CarbonImmutable $month, ?string $date, ?Schedule $chosen, ?CarbonInterface $now = null): array
    {
        $now = $this->availability->now($now);
        $today = $this->availability->today($now)->toDateString();
        [$first, $last] = $this->monthRange($now);
        $booking = BarangaySetting::sameDayBooking();
        $days = $this->availability->month($month->year, $month->month, $now, $booking);
        $bookable = array_keys(array_filter($days, fn (array $day) => AvailabilityStatus::from($day['status'])->isBookable()));
        $chosenDate = $chosen?->date->toDateString();
        $selected = match (true) {
            $date !== null && isset($days[$date]) => $date,
            $chosenDate !== null && isset($days[$chosenDate]) => $chosenDate,
            default => $bookable[0] ?? null,
        };

        $cells = [];
        foreach ($days as $key => $day) {
            $cells[$key] = $this->cell(CarbonImmutable::parse($key, 'Asia/Manila'), $day, $key === $today, $key === $selected);
        }
        $sessions = $selected ? $this->sessions($selected, $days[$selected]['slots'], $chosen?->id, $booking, $now) : [];
        $leading = array_fill(0, $month->dayOfWeekIso - 1, null);
        $weeks = array_chunk([...$leading, ...array_values($cells)], 7);
        $weeks[] = array_pad(array_pop($weeks), 7, null);

        return [
            'month' => $month,
            'previous' => $month->gt($first) ? $month->subMonth()->format('Y-m') : null,
            'next' => $month->lt($last) ? $month->addMonth()->format('Y-m') : null,
            'weeks' => $weeks,
            'bookableDays' => array_map(fn (string $key) => $cells[$key], $bookable),
            'selected' => $selected ? $cells[$selected] : null,
            'sessions' => $sessions,
            'sameDayNote' => $selected === $today && collect($sessions)->contains('bookable', true) && $booking->needsPrepareNote()
                ? SameDayBooking::PREPARE_NOTE : null,
            'todayClosed' => $cells[$today]['closedToday'] ?? false,
            'nextOpenDay' => ($cells[$today]['closedToday'] ?? false) ? $this->nextOpenDay($cells, $bookable, $now, $booking) : null,
            'emptyNote' => $bookable === [] ? $this->emptyNote($month->lt($last), $now, $booking) : null,
            'windowDays' => max(0, (int) config('scheduling.max_days_ahead', 60)),
        ];
    }

    private function cell(CarbonImmutable $date, array $day, bool $isToday, bool $isSelected): array
    {
        $status = AvailabilityStatus::from($day['status']);
        // Hindi pa tapos ang araw; ang sessions lang ang huminto sa pagtanggap.
        $closedToday = $isToday && $status === AvailabilityStatus::Past;
        $label = $closedToday ? 'Unavailable' : $status->label();
        $text = $label.($day['reason'] ? ', '.$day['reason'] : '');

        return [
            'key' => $day['date'], 'number' => $date->day, 'status' => $day['status'], 'label' => $label, 'closedToday' => $closedToday,
            'reason' => $day['reason'], 'bookable' => $status->isBookable(), 'today' => $isToday, 'selected' => $isSelected,
            'heading' => $date->format('l, F j, Y'), 'short' => $date->format('D, M j'),
            'aria' => $date->format('l, F j, Y').': '.$text.($isToday ? ', today' : '').($isSelected ? ', selected' : ''),
            'note' => match ($status) {
                AvailabilityStatus::Closed => 'The office is closed on this day'.($day['reason'] ? ': '.$day['reason'] : '').'.',
                AvailabilityStatus::Full => 'This day is full. Please choose another day.',
                AvailabilityStatus::Past => $closedToday ? 'Booking for today has closed. Please choose another day.' : 'This day has passed. Please choose another day.',
                AvailabilityStatus::NotOpenYet => 'This day is not open for booking yet.',
                AvailabilityStatus::NoSlots => 'There are no sessions on this day.',
                default => null,
            },
        ];
    }

    /**
     * Hindi isinasama ang sessions na hindi na tumatanggap ng booking.
     *
     * @param  list<array{id: int, start_time: string, end_time: string, remaining: int, status: string}>  $slots
     */
    private function sessions(string $date, array $slots, ?int $chosenId, SameDayBooking $booking, CarbonImmutable $now): array
    {
        $weekday = CarbonImmutable::parse($date)->dayOfWeek;

        return array_map(function (array $slot) use ($date, $weekday, $chosenId, $booking, $now) {
            $status = AvailabilityStatus::from($slot['status']);
            $places = $slot['remaining'].' '.($slot['remaining'] === 1 ? 'place' : 'places').' left';

            return [
                'id' => $slot['id'], 'status' => $slot['status'], 'bookable' => $status->isBookable(),
                'session' => OfficeHour::sessionNameFor($slot['start_time'], $slot['end_time']),
                'morning' => $slot['start_time'] < '12:00',
                'specialHours' => OfficeHour::isSpecialTime($weekday, $slot['start_time'], $slot['end_time']) ? OfficeHour::SPECIAL_HOURS_LABEL : null,
                'time' => Schedule::formatRange($slot['start_time'], $slot['end_time']),
                'label' => Schedule::labelFor($slot['start_time'], $slot['end_time']),
                'note' => match ($status) {
                    AvailabilityStatus::Full => 'Full',
                    AvailabilityStatus::FewLeft => 'Few left · '.$places,
                    default => $places,
                },
                // Session lang ngayong araw ang puwedeng ganito kalapit sa closing time.
                'closingSoon' => $status->isBookable() ? $booking->closingSoonNote($date, $slot['start_time'], $slot['end_time'], $now) : null,
                'chosen' => $status->isBookable() && $slot['id'] === $chosenId,
            ];
        }, array_values(array_filter($slots, fn (array $slot) => $slot['status'] !== AvailabilityStatus::Past->value)));
    }

    /** Susunod na araw na may bakante, para sa gustong ngayon; susunod na buwan lang kapag wala na sa buwang ito. */
    private function nextOpenDay(array $cells, array $bookable, CarbonImmutable $now, SameDayBooking $booking): ?array
    {
        if ($bookable !== []) {
            return ['key' => $bookable[0], 'heading' => $cells[$bookable[0]]['heading']];
        }
        $slot = $this->openSlots($now, $booking)->chronological()->first(['id', 'date']);

        return $slot ? ['key' => $slot->date->toDateString(), 'heading' => $slot->date->format('l, F j, Y')] : null;
    }

    private function openSlots(CarbonImmutable $now, SameDayBooking $booking): Builder
    {
        return Schedule::openForBooking($booking, $now, $this->availability->lastBookableDate($now))
            ->excludingDates($this->availability->closedDatesInWindow($now));
    }

    /** Hinahanap lang kapag walang bukas na petsa sa ipinapakitang buwan. */
    private function emptyNote(bool $hasNext, CarbonImmutable $now, SameDayBooking $booking): string
    {
        $anyOpen = $this->openSlots($now, $booking)->exists();

        return match (true) {
            ! $anyOpen => 'No schedules are open yet. Please check again later.',
            $hasNext => 'No open dates this month. Try next month.',
            default => 'No open dates this month. Try the previous month.',
        };
    }
}
