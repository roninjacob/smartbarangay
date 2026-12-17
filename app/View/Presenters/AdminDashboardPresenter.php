<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use App\Support\ServiceFee;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Display data for the Admin dashboard. Built from data the controller already loaded; it runs no queries.
 *
 * @phpstan-type Row array{reservation: Reservation, name: string, service: string, checkin: string, tone: string}
 */
final class AdminDashboardPresenter
{
    /**
     * @param  array<string, int>  $counts  reservations per status value
     * @param  array{today: string, month: string, paid_today: int, ready_unpaid: int, integrity_issues: int}  $collections
     * @param  Collection<int, Schedule>  $sessions  today's active sessions with occupied_reservations_count
     * @param  Collection<int, Reservation>  $appointments  today's agenda (Reservation::dayAgenda)
     */
    public function __construct(
        private readonly User $viewer,
        private readonly CarbonInterface $now,
        private readonly array $counts,
        private readonly int $monthRequests,
        private readonly array $collections,
        private readonly Collection $sessions,
        private readonly Collection $appointments,
    ) {}

    public function greeting(): string
    {
        $hour = $this->now->hour;
        $part = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $first = filled($this->viewer->first_name) ? $this->viewer->first_name : Str::before(trim($this->viewer->name).' ', ' ');

        return $part.', '.$first;
    }

    public function date(): CarbonInterface
    {
        return $this->now;
    }

    /** "Office open 8:00 AM – 5:00 PM" from today's active sessions, or a closed note. */
    public function officeLine(): string
    {
        if ($this->sessions->isEmpty()) {
            return 'No office sessions today';
        }

        return 'Office open '.Schedule::formatRange($this->sessions->min('start_time'), $this->sessions->max('end_time'));
    }

    public function waitingForReview(): int
    {
        return $this->counts[ReservationStatus::Pending->value] + $this->counts[ReservationStatus::UnderReview->value];
    }

    /**
     * The four stat cards (mockup screen 1). "prefix" and "decimals" let the count-up print the same text as the server.
     *
     * @return list<array{label: string, value: int|float, formatted: ?string, prefix: string, decimals: int, icon: string, tone: string, note: string, href: string}>
     */
    public function stats(): array
    {
        $pending = $this->counts[ReservationStatus::Pending->value];
        $review = $this->counts[ReservationStatus::UnderReview->value];
        $ready = $this->counts[ReservationStatus::ReadyForPickup->value];

        return [
            ['label' => 'Requests this month', 'value' => $this->monthRequests, 'formatted' => null, 'prefix' => '', 'decimals' => 0, 'icon' => 'inbox', 'tone' => 'approved',
                'note' => 'Submitted since '.$this->now->copy()->startOfMonth()->format('F j'), 'href' => route('admin.reservations.index')],
            ['label' => 'Waiting for review', 'value' => $pending + $review, 'formatted' => null, 'prefix' => '', 'decimals' => 0, 'icon' => 'search', 'tone' => 'pending',
                'note' => $pending.' Pending · '.$review.' Under Review', 'href' => route('admin.reservations.index', ['followup' => 'awaiting_review'])],
            ['label' => 'Ready for pickup', 'value' => $ready, 'formatted' => null, 'prefix' => '', 'decimals' => 0, 'icon' => 'bag', 'tone' => 'ready_for_pickup',
                'note' => $this->collections['ready_unpaid'].' with a fee still unpaid', 'href' => route('admin.reservations.index', ['status' => ReservationStatus::ReadyForPickup->value])],
            ['label' => 'Collected this month', 'value' => (float) $this->collections['month'], 'formatted' => ServiceFee::format($this->collections['month']),
                'prefix' => '₱', 'decimals' => 2, 'icon' => 'cash', 'tone' => 'completed', 'note' => 'Paid on-site, recorded by Admin', 'href' => route('admin.reports.collections')],
        ];
    }

    /** One line under the stats so today's collections stay visible. */
    public function collectionsToday(): string
    {
        $paid = $this->collections['paid_today'];

        return 'Collected today: '.ServiceFee::format($this->collections['today']).' from '.$paid.' '.Str::plural('payment', $paid).' · Philippine time';
    }

    public function integrityIssues(): int
    {
        return $this->collections['integrity_issues'];
    }

    public function appointmentCount(): int
    {
        return $this->appointments->count();
    }

    public function appointmentSummary(): string
    {
        $count = $this->appointmentCount();

        return ($count === 0 ? 'No residents' : $count.' '.Str::plural('resident', $count)).' booked · '.$this->now->format('l, F j');
    }

    /**
     * Today's sessions in time order with their requests; requests on another slot (made by hand, turned off or legacy)
     * follow under their own time.
     *
     * @return list<array{title: string, booked: ?string, percent?: int, left?: string, rows: list<Row>}>
     */
    public function appointmentGroups(): array
    {
        $bySlot = $this->appointments->groupBy('schedule_id');
        $groups = [];
        foreach ($this->sessions as $session) {
            $left = max(0, $session->capacity - $session->occupied_reservations_count);
            $groups[] = ['title' => $this->sessionTitle($session),
                'booked' => $session->occupied_reservations_count.' of '.$session->capacity.' places booked',
                'percent' => $session->capacity > 0 ? (int) min(100, round($session->occupied_reservations_count * 100 / $session->capacity)) : 0,
                'left' => $left === 0 ? 'Full' : $left.' '.Str::plural('place', $left).' left',
                'rows' => $this->rows($bySlot->pull($session->id, collect()))];
        }
        foreach ($bySlot as $rows) {
            $groups[] = ['title' => $this->sessionTitle($rows->first()->appointment),
                'booked' => null, 'rows' => $this->rows($rows)];
        }

        return $groups;
    }

    /** "Morning · 8:00 AM – 12:00 PM", or only the time when the session has no name. */
    private function sessionTitle(Schedule $session): string
    {
        return $session->sessionName() === null ? $session->timeRange() : $session->sessionName().' · '.$session->timeRange();
    }

    /** @return list<array{label: string, note: string, icon: string, href: string}> */
    public function quickActions(): array
    {
        $waiting = $this->waitingForReview();

        return [
            ['label' => 'Scan a QR ticket', 'note' => 'Verify a resident at the counter', 'icon' => 'qr', 'href' => route('admin.qr-verification.index')],
            ['label' => 'Review requests', 'note' => $waiting.' waiting', 'icon' => 'inbox', 'href' => route('admin.reservations.index', ['followup' => 'awaiting_review'])],
            ['label' => 'Open the calendar', 'note' => 'Sessions, office hours and holidays', 'icon' => 'calendar', 'href' => route('admin.schedules.calendar')],
            ['label' => 'See reports', 'note' => 'Requests, collections and activity', 'icon' => 'chart', 'href' => route('admin.reports.reservations')],
        ];
    }

    /** @return list<Row> */
    private function rows(Collection $reservations): array
    {
        return $reservations->map(function (Reservation $reservation) {
            [$checkin, $tone] = match (true) {
                $reservation->arrival !== null => ['Checked in '.Carbon::parse($reservation->arrival->verified_at)->timezone('Asia/Manila')->format('g:i A'), 'done'],
                $reservation->status === ReservationStatus::Completed => ['Collected', 'done'],
                $reservation->status === ReservationStatus::ReadyForPickup => ['Not arrived', 'waiting'],
                $reservation->status === ReservationStatus::Approved => ['Not ready for pickup yet', 'muted'],
                default => ['Needs review first', 'attention'],
            };

            return ['reservation' => $reservation, 'name' => $reservation->submitted_name, 'service' => $reservation->service->name,
                'checkin' => $checkin, 'tone' => $tone];
        })->values()->all();
    }
}
