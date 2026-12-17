<?php

namespace App\View\Presenters;

use App\Http\Requests\Admin\ReservationReportRequest;
use App\Support\ServiceFee;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The shared Reports layout (06F): header with Print and Download CSV, the period presets, the selected range
 * in words, removable filter chips, the KPI cards and the print header. It only reads the filters, the resolved
 * period and the data the report services already returned; it runs no queries.
 */
class ReportPagePresenter
{
    public const PRESETS = ['today', 'week', 'month', 'last_month', 'year'];

    private const PAGES = [
        'reservations' => ['Reservation Report', 'Requests submitted in this period, by status. Times are Philippine time. Status is the request\'s current status.'],
        'collections' => ['Collections', 'Payments recorded at the barangay hall in this period. Based on payment time, Philippine time. Payments that need checking are not added to the totals.'],
        'checkins' => ['Recorded Check-ins', 'Residents whose arrival was confirmed by an admin in this period. A QR scan alone is not counted. Philippine time.'],
        'documents' => ['Finalized PDFs', 'Certificates finalized in this period. A finalized certificate is not proof that it was printed or released. Philippine time.'],
    ];

    public function __construct(
        private readonly string $kind,
        private readonly array $filters,
        private readonly array $period,
        private readonly ?array $report = null,
        private readonly ?ReportChartPresenter $charts = null,
    ) {}

    public function title(): string
    {
        return self::PAGES[$this->kind][0];
    }

    public function explanation(): string
    {
        return self::PAGES[$this->kind][1];
    }

    public function url(array $changes = []): string
    {
        $query = array_filter([...$this->filters, ...$changes], fn ($value) => $value !== null && $value !== '');
        if (($query['period'] ?? 'month') !== 'custom') {
            unset($query['start'], $query['end']);
        }
        if (($query['period'] ?? 'month') !== 'date') {
            unset($query['date']);
        }
        if (($query['period'] ?? null) === 'month') {
            unset($query['period']);
        }
        if (($query['view'] ?? null) === 'valid') {
            unset($query['view']);
        }

        return route('admin.reports.'.$this->kind, $query);
    }

    public function csvUrl(): string
    {
        return route('admin.reports.'.$this->kind.'.export', $this->filters);
    }

    public function period(): string
    {
        return $this->filters['period'] ?? 'month';
    }

    /** The five preset buttons; Custom is the form beside them. */
    public function presets(): array
    {
        return array_map(fn ($key) => ['key' => $key, 'label' => ReservationReportRequest::MODES[$key],
            'url' => $this->url(['period' => $key, 'page' => null]), 'current' => $this->period() === $key], self::PRESETS);
    }

    public function customOpen(): bool
    {
        return in_array($this->period(), ['custom', 'date'], true);
    }

    public function customStart(): string
    {
        return $this->filters['start'] ?? ($this->filters['date'] ?? $this->period['start']->toDateString());
    }

    public function customEnd(): string
    {
        return $this->filters['end'] ?? ($this->filters['date'] ?? $this->period['end']->toDateString());
    }

    /** "December 8, 2026", "December 1–31, 2026", "November 3 – December 2, 2026" or "Dec 30, 2025 – Jan 5, 2026". */
    public function range(): string
    {
        return self::words($this->period['start'], $this->period['end']);
    }

    public static function words(CarbonImmutable $start, CarbonImmutable $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->format('F j, Y');
        }
        if ($start->isSameMonth($end)) {
            return $start->format('F j').'–'.$end->format('j, Y');
        }
        if ($start->isSameYear($end)) {
            return $start->format('F j').' – '.$end->format('F j, Y');
        }

        return $start->format('M j, Y').' – '.$end->format('M j, Y');
    }

    /** Applied filters other than the default (This month, valid payments), each with a link that removes it. */
    public function chips(): array
    {
        $chips = [];
        if ($this->period() !== 'month') {
            $label = in_array($this->period(), ['custom', 'date'], true) ? $this->range() : ReservationReportRequest::MODES[$this->period()];
            $chips[] = ['label' => 'Period: '.$label, 'url' => $this->url(['period' => 'month', 'page' => null])];
        }
        if ($this->kind === 'collections' && ($this->filters['view'] ?? 'valid') === 'integrity') {
            $chips[] = ['label' => 'Table: Needs checking', 'url' => $this->url(['view' => 'valid', 'page' => null])];
        }

        return $chips;
    }

    public function resetUrl(): string
    {
        return route('admin.reports.'.$this->kind);
    }

    /** Printed-on line for the print header, Philippine time. */
    public function printedAt(): string
    {
        return CarbonImmutable::now('Asia/Manila')->format('M j, Y, g:i A');
    }

    /**
     * The page's charts as view variables: overTime and byService on every report, byStatus on Reservations.
     * Each is null when there is nothing to draw, so the view shows its empty state instead.
     */
    public function charts(): array
    {
        if ($this->report === null || $this->charts === null) {
            return ['overTime' => null, 'byService' => null, 'byStatus' => null];
        }
        $report = $this->report;
        [$noun, $nounPlural] = $this->kind === 'documents' ? ['finalized PDF', 'finalized PDFs'] : ['check-in', 'check-ins'];

        return match ($this->kind) {
            'reservations' => [
                'overTime' => $this->charts->columns($report['series'], $report['bucket'], 'request', 'requests'),
                'byService' => $this->charts->requestServices($report['services']),
                'byStatus' => $this->charts->donut($report['counts'], (int) $report['total']),
            ],
            'collections' => [
                'overTime' => $this->charts->line($report['series'], $report['bucket'], (string) $report['amount'], (int) $report['count']),
                'byService' => $this->charts->collectionServices($report['ranking']),
                'byStatus' => null,
            ],
            default => [
                'overTime' => $this->charts->columns($report['series'], $report['bucket'], $noun, $nounPlural),
                'byService' => $this->charts->eventServices($report['ranking'], $noun, $nounPlural),
                'byStatus' => null,
            ],
        };
    }

    /** Three or four KPI cards built from figures the report service already returned. */
    public function kpis(): array
    {
        if ($this->report === null) {
            return [];
        }

        return match ($this->kind) {
            'reservations' => $this->reservationKpis(),
            'collections' => $this->collectionKpis(),
            default => $this->eventKpis(),
        };
    }

    private function reservationKpis(): array
    {
        $counts = $this->report['counts'];
        $total = (int) $this->report['total'];
        $completed = (int) $counts['completed'];
        $open = $counts['pending'] + $counts['under_review'] + $counts['approved'] + $counts['ready_for_pickup'];
        $closed = $counts['cancelled'] + $counts['rejected'];

        return [
            $this->kpi('Total requests', $total, 'document', 'Submitted in '.$this->range()),
            $this->kpi('Completed', $completed, 'check-circle', $total > 0 ? $this->share($completed, $total).' of these requests' : 'None yet', 'ok'),
            $this->kpi('Still in progress', $open, 'clock', 'Pending to Ready for Pickup', 'warn'),
            $this->kpi('Cancelled or rejected', $closed, 'x-circle', $total > 0 ? $this->share($closed, $total).' of these requests' : 'None', 'danger'),
        ];
    }

    /** Reservation Report: what happened in the period, counted on the day it happened. */
    public function events(): array
    {
        $tiles = [
            'printed' => ['Printed', 'print', 'ok', 'Certificates printed; reprints are not counted again'],
            'released' => ['Released', 'check-circle', 'ok', 'Handed to the resident'],
            'payments' => ['Payments', 'cash', 'ok', 'Recorded at the hall'],
            'day_changed' => ['Pickup day changed', 'calendar', 'info', 'Moved to another day'],
            'missed' => ['Missed pickups', 'clock', 'warn', 'Marked as missed'],
            'reopened' => ['Reopened', 'refresh', 'info', 'Closed, then given another chance'],
            'voided' => ['Voided printouts', 'x-circle', 'danger', 'Printed copies that became void'],
        ];

        return array_map(fn (array $tile, string $key) => ['key' => $key, 'label' => $tile[0], 'icon' => $tile[1], 'tone' => $tile[2], 'note' => $tile[3],
            'count' => (int) $this->report['events'][$key]], $tiles, array_keys($tiles));
    }

    private function collectionKpis(): array
    {
        $amount = (string) $this->report['amount'];
        $count = (int) $this->report['count'];
        $average = $count > 0 ? (string) BigDecimal::of($amount)->dividedBy($count, 2, RoundingMode::HALF_UP) : '0.00';
        $issues = (int) $this->report['integrity_count'];

        return [
            $this->kpi('Amount collected', $amount, 'cash', 'From '.number_format($count).' '.($count === 1 ? 'payment' : 'payments'), 'ok', ServiceFee::format($amount), '₱', 2),
            $this->kpi('Payments recorded', $count, 'check-circle', 'Valid payments in this period'),
            $this->kpi('Average payment', $average, 'chart', $count > 0 ? 'Amount collected ÷ payments' : 'No payments yet', null, ServiceFee::format($average), '₱', 2),
            $this->kpi('Needs checking', $issues, 'alert', $issues > 0 ? 'Left out of the totals; review below' : 'Every payment matches its fee', $issues > 0 ? 'danger' : null),
        ];
    }

    private function eventKpis(): array
    {
        $documents = $this->kind === 'documents';
        $count = (int) $this->report['count'];
        $issues = (int) $this->report['issues'];
        $bucket = $this->report['bucket'];
        $peak = collect($this->report['series'])->sortByDesc('count')->first();
        $top = $this->report['ranking'][0] ?? null;
        $busiest = $peak && $peak['count'] > 0 ? $this->charts?->bucketLabel($peak['label'], $bucket) : null;

        return [
            $this->kpi($documents ? 'Certificates finalized' : 'Check-ins recorded', $count, $documents ? 'document' : 'check-circle', 'In '.$this->range().(($this->report['voided'] ?? 0) > 0 ? ' · '.number_format($this->report['voided']).' void not counted' : ''), 'ok'),
            $this->kpi('Busiest '.$bucket, $busiest ?? 'None', 'calendar', $busiest ? number_format($peak['count']).' '.$this->noun((int) $peak['count']) : 'Nothing recorded yet', null, $busiest ?? 'None'),
            $this->kpi('Top service', $top['name'] ?? 'None', 'services', $top ? number_format($top['count']).' '.$this->noun((int) $top['count']) : 'Nothing recorded yet', null, $top['name'] ?? 'None'),
            $this->kpi('Needs checking', $issues, 'alert', $issues > 0 ? 'Not counted in the totals' : 'All records are complete', $issues > 0 ? 'danger' : null),
        ];
    }

    private function noun(int $count): string
    {
        return $this->kind === 'documents' ? ($count === 1 ? 'certificate' : 'certificates') : ($count === 1 ? 'check-in' : 'check-ins');
    }

    private function share(int $part, int $total): string
    {
        return round(100 * $part / $total).'%';
    }

    private function kpi(string $label, int|string $value, string $icon, string $note, ?string $tone = null, ?string $formatted = null, string $prefix = '', int $decimals = 0): array
    {
        return compact('label', 'value', 'icon', 'note', 'tone', 'formatted', 'prefix', 'decimals');
    }
}
