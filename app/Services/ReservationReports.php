<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Query at data ng Reservation report. */
class ReservationReports
{
    /** Kinukuwenta ang period (from/until) galing sa filters. */
    public function period(array $filters): array
    {
        $today = CarbonImmutable::now('Asia/Manila')->startOfDay();
        [$start, $end] = match ($filters['period'] ?? 'month') {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'week' => [$today->startOfWeek(1), $today->startOfWeek(1)->addDays(6)],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            'year' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'date' => [$this->day($filters['date']), $this->day($filters['date'])],
            'custom' => [$this->day($filters['start']), $this->day($filters['end'])],
            default => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
        };

        return ['start' => $start, 'end' => $end, 'from' => $start->utc()->format('Y-m-d H:i:s'),
            'until' => $end->addDay()->utc()->format('Y-m-d H:i:s')];
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila');
    }

    /** Query: bilang ng requests ayon sa status, service at petsa, pati chart data. */
    public function data(array $filters, array $period): array
    {
        // Iisang read snapshot para tugma ang validation, bilang at paging.
        return DB::transaction(function () use ($filters, $period) {
            $queries = app(ReportQueries::class);
            $base = $queries->build('reservations', $period)['base'];
            $counts = $queries->reservationCounts($base);
            $days = (int) $period['start']->diffInDays($period['end']) + 1;
            // Nililimitahan ang laki ng chart sa mahabang range nang hindi binabawasan ang data ng report.
            $bucket = $days === 1 ? 'hour' : ($days <= 93 ? 'day' : ($days <= 731 ? 'month' : 'year'));
            $format = ['hour' => 'Y-m-d H:00', 'day' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y'][$bucket];
            $sqlFormat = ['hour' => '%Y-%m-%d %H:00', 'day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y'][$bucket];
            $expression = DB::getDriverName() === 'sqlite'
                ? "strftime('$sqlFormat', reservations.created_at, '+8 hours')"
                : "DATE_FORMAT(DATE_ADD(reservations.created_at, INTERVAL 8 HOUR), '$sqlFormat')";
            $totals = (clone $base)->selectRaw("$expression AS bucket, COUNT(*) AS total")->groupByRaw($expression)->pluck('total', 'bucket');
            $cursor = match ($bucket) {
                'month' => $period['start']->startOfMonth(), 'year' => $period['start']->startOfYear(), default => $period['start'],
            };
            $series = [];
            while ($cursor <= $period['end']->endOfDay()) {
                $key = $cursor->format($format);
                $series[] = ['label' => $key, 'count' => (int) ($totals[$key] ?? 0)];
                $cursor = match ($bucket) {
                    'hour' => $cursor->addHour(), 'day' => $cursor->addDay(), 'month' => $cursor->addMonth(), 'year' => $cursor->addYear(),
                };
            }
            $services = (clone $base)->join('services', 'services.id', '=', 'reservations.service_id')
                ->select('services.id', 'services.name')->selectRaw('COUNT(*) AS total')->groupBy('services.id', 'services.name')
                ->orderByDesc('total')->orderBy('services.id')->limit(5)->get();

            return ['total' => array_sum($counts), 'counts' => $counts, 'events' => $queries->events($period),
                'series' => $series, 'bucket' => $bucket, 'services' => $services,
                'reservations' => $queries->details('reservations', $base)
                    ->orderByDesc('reservations.created_at')->orderByDesc('reservations.id')->paginate(15)->appends($filters)];
        });
    }
}
