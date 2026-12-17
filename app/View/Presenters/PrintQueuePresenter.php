<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\CertificatePrints;
use App\Services\GeneratedReservationDocuments;
use App\Support\PrintDay;
use Illuminate\Support\Collection;

/** Display data of the "Print today" page, from the lists PrintQueue prepared. No queries. */
final class PrintQueuePresenter
{
    public function __construct(private readonly PrintDay $day) {}

    public function date(): string
    {
        return $this->day->date->toDateString();
    }

    public function dayLabel(): string
    {
        return $this->day->date->format('l, F j, Y');
    }

    public function isToday(): bool
    {
        return $this->day->date->isSameDay(now('Asia/Manila'));
    }

    public function heading(): string
    {
        $when = $this->isToday() ? 'today' : 'for '.$this->day->date->format('F j');

        return match ($count = $this->printCount()) {
            0 => 'Nothing to print '.$when,
            1 => '1 certificate to print '.$when,
            default => $count.' certificates to print '.$when,
        };
    }

    /** @return list<array{label: string, url: string, current: bool}> */
    public function shortcuts(): array
    {
        $tomorrow = now('Asia/Manila')->addDay();

        return [
            ['label' => 'Today', 'url' => route('admin.print-queue.index'), 'current' => $this->isToday()],
            ['label' => 'Tomorrow', 'url' => route('admin.print-queue.index', ['date' => $tomorrow->toDateString()]), 'current' => $this->day->date->isSameDay($tomorrow)],
        ];
    }

    public function printCount(): int
    {
        return $this->day->toPrint()->count();
    }

    /** One click prints at most one batch; the next click continues with the rest. */
    public function printLabel(): string
    {
        $count = $this->printCount();

        return $count > CertificatePrints::BATCH ? 'Print the first '.CertificatePrints::BATCH : 'Print all ('.$count.')';
    }

    public function main(): array
    {
        return $this->rows($this->day->main());
    }

    public function printed(): array
    {
        return $this->rows($this->day->printed());
    }

    public function others(): array
    {
        return $this->rows($this->day->others());
    }

    public function othersLabel(): string
    {
        $count = $this->day->others()->count();

        return $count === 1 ? '1 other will be printed when they arrive' : $count.' others will be printed when they arrive';
    }

    /**
     * Printed certificates whose request is still Approved.
     *
     * @return list<int>
     */
    public function readyIds(): array
    {
        return $this->day->printed()->pluck('reservation')->where('status', ReservationStatus::Approved)->pluck('id')->values()->all();
    }

    private function rows(Collection $rows): array
    {
        return $rows->map(fn (array $row) => $this->row($row['reservation'], $row['block'], $row['why']))->all();
    }

    private function row(Reservation $reservation, ?string $block, ?string $why): array
    {
        $plan = PickupPlanSummary::for($reservation);
        $printed = $reservation->document?->printed_at;

        return [
            'id' => $reservation->id,
            'user' => $reservation->user,
            'name' => $reservation->submitted_name,
            'service' => $reservation->service->name,
            'time' => $reservation->hasOtherPickupDay() ? 'Changed from '.$reservation->appointment->date->format('F j') : $reservation->appointment_time_range,
            'status' => $reservation->status,
            'url' => route('admin.reservations.show', $reservation),
            'badge' => match (true) {
                $printed !== null => ['label' => 'Printed '.$printed->timezone('Asia/Manila')->format('M j, g:i A'), 'tone' => 'ok', 'icon' => 'print'],
                $why !== null && $why !== $plan['label'] => ['label' => $why, 'tone' => 'neutral', 'icon' => $block === null ? 'clock' : 'lock'],
                $reservation->arrival !== null => ['label' => 'Checked in', 'tone' => 'ok', 'icon' => 'pin'],
                default => $plan,
            },
            'block' => $block,
            'fixUrl' => GeneratedReservationDocuments::needsOfficials($block) ? route('admin.settings.edit').'#barangay-officials' : null,
            'printUrl' => $block === null && $reservation->document_template_snapshot ? route('admin.reservations.document.print-now', $reservation) : null,
            'printLabel' => $printed ? 'Print again' : 'Print',
        ];
    }
}
