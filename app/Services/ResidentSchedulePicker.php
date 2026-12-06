<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Models\OfficeHour;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The resident "Choose your schedule" step: a month grid and the session cards of one date. Every status
 * comes from ScheduleAvailability; this class only arranges it. The output holds dates, statuses, places
 * left and times, never names, request ids or capacities.
 */
class ResidentSchedulePicker
{
    public function __construct(private readonly ScheduleAvailability $availability) {}

    /** The first candidate month (Y-m) inside the bookable range: current Philippine month through the last bookable date's month. */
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
        $days = $this->availability->month($month->year, $month->month, $now);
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
            'sessions' => $selected ? $this->sessions($days[$selected]['slots'], $chosen?->id) : [],
            'emptyNote' => $bookable === [] ? $this->emptyNote($month->lt($last), $now) : null,
            'windowDays' => max(0, (int) config('scheduling.max_days_ahead', 60)),
        ];
    }

    private function cell(CarbonImmutable $date, array $day, bool $isToday, bool $isSelected): array
    {
        $status = AvailabilityStatus::from($day['status']);
        $text = $status->label().($day['reason'] ? ', '.$day['reason'] : '');

        return [
            'key' => $day['date'], 'number' => $date->day, 'status' => $day['status'], 'label' => $status->label(),
            'reason' => $day['reason'], 'bookable' => $status->isBookable(), 'today' => $isToday, 'selected' => $isSelected,
            'heading' => $date->format('l, F j, Y'), 'short' => $date->format('D, M j'),
            'aria' => $date->format('l, F j, Y').': '.$text.($isToday ? ', today' : '').($isSelected ? ', selected' : ''),
            'note' => match ($status) {
                AvailabilityStatus::Closed => 'The office is closed on this day'.($day['reason'] ? ': '.$day['reason'] : '').'.',
                AvailabilityStatus::Full => 'This day is full. Please choose another day.',
                AvailabilityStatus::Past => 'This day has passed. Please choose another day.',
                AvailabilityStatus::NotOpenYet => 'This day is not open for booking yet.',
                AvailabilityStatus::NoSlots => 'There are no sessions on this day.',
                default => null,
            },
        ];
    }

    /** @param  list<array{id: int, start_time: string, end_time: string, remaining: int, status: string}>  $slots */
    private function sessions(array $slots, ?int $chosenId): array
    {
        return array_map(function (array $slot) use ($chosenId) {
            $status = AvailabilityStatus::from($slot['status']);
            $places = $slot['remaining'].' '.($slot['remaining'] === 1 ? 'place' : 'places').' left';

            return [
                'id' => $slot['id'], 'status' => $slot['status'], 'bookable' => $status->isBookable(),
                'session' => OfficeHour::sessionNameFor($slot['start_time'], $slot['end_time']),
                'time' => Schedule::formatRange($slot['start_time'], $slot['end_time']),
                'label' => Schedule::labelFor($slot['start_time'], $slot['end_time']),
                'note' => match ($status) {
                    AvailabilityStatus::Past => 'Already started',
                    AvailabilityStatus::Full => 'Full',
                    AvailabilityStatus::FewLeft => 'Few left · '.$places,
                    default => $places,
                },
                'chosen' => $status->isBookable() && $slot['id'] === $chosenId,
            ];
        }, $slots);
    }

    /** Only looked up when the shown month has no open date. */
    private function emptyNote(bool $hasNext, CarbonImmutable $now): string
    {
        $anyOpen = Schedule::openForBooking($now, $this->availability->lastBookableDate($now))
            ->excludingDates($this->availability->closedDatesInWindow($now))->exists();

        return match (true) {
            ! $anyOpen => 'No schedules are open yet. Please check again later.',
            $hasNext => 'No open dates this month. Try next month.',
            default => 'No open dates this month. Try the previous month.',
        };
    }
}
