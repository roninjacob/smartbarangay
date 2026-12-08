<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Support\ServiceFee;
use Carbon\CarbonImmutable;

/**
 * Chart geometry for the report pages, drawn like the charts of docs/design/direction-d.html (screen 3):
 * a column chart over time, horizontal service bars, a status donut and a collections line. Each method takes
 * the data the report services already return and gives the view plain numbers, labels and a title that states
 * the takeaway. Exact values stay in the tables under each chart.
 */
class ReportChartPresenter
{
    private const BUCKET_NOUNS = ['hour' => 'hour', 'day' => 'day', 'month' => 'month', 'year' => 'year'];

    /** Donut colours follow the mockup: Completed green, Ready gold, Approved blue, and so on. */
    private const STATUS_COLOURS = [
        'completed' => 'var(--ds-c3)', 'ready_for_pickup' => 'var(--ds-c2)', 'approved' => 'var(--ds-c1)',
        'under_review' => 'var(--ds-c4)', 'pending' => 'var(--ds-c5)', 'rejected' => 'var(--ds-c6)', 'cancelled' => 'var(--ds-c7)',
    ];

    /** Columns over time (requests or recorded events per bucket). Null when there is nothing to draw. */
    public function columns(array $series, string $bucket, string $noun, string $nounPlural): ?array
    {
        $values = array_map(fn ($row) => (int) $row['count'], $series);
        $peak = $values === [] ? 0 : max($values);
        if ($peak === 0) {
            return null;
        }

        [$top, $ticks] = $this->scale($peak);
        $count = count($series);
        $slot = 504 / $count;
        $width = min(46, $slot * .62);
        $every = (int) ceil($count / 8);
        $columns = [];
        foreach ($series as $index => $row) {
            $value = (int) $row['count'];
            $height = 200 * $value / $top;
            $x = 44 + $slot * $index + ($slot - $width) / 2;
            $columns[] = [
                'x' => round($x, 1), 'y' => round(226 - $height, 1), 'width' => round($width, 1), 'height' => round($height, 1),
                'centre' => round($x + $width / 2, 1), 'value' => $value, 'peak' => $value === $peak,
                'label' => $this->shortLabel($row['label'], $bucket), 'showLabel' => $index % $every === 0,
                'title' => $this->longLabel($row['label'], $bucket).': '.$value.' '.($value === 1 ? $noun : $nounPlural),
                'delay' => min($index, 12) * 70,
            ];
        }
        $peaks = array_values(array_filter($series, fn ($row) => (int) $row['count'] === $peak));
        $title = count($peaks) === 1
            ? $this->longLabel($peaks[0]['label'], $bucket).' was the busiest '.self::BUCKET_NOUNS[$bucket].': '.$peak.' '.($peak === 1 ? $noun : $nounPlural)
            : 'The busiest '.self::BUCKET_NOUNS[$bucket].'s had '.$peak.' '.($peak === 1 ? $noun : $nounPlural).' each ('.count($peaks).' tied)';

        return ['title' => $title, 'columns' => $columns, 'values' => $count <= 16,
            'ticks' => array_map(fn ($tick) => ['y' => round(226 - 200 * $tick / $top, 1), 'label' => number_format($tick)], $ticks),
            'axis' => ['x' => ucfirst(self::BUCKET_NOUNS[$bucket]).' (Philippine time)', 'y' => ucfirst($nounPlural)],
            'table' => ['headers' => [ucfirst(self::BUCKET_NOUNS[$bucket]), ucfirst($nounPlural)],
                'rows' => array_map(fn ($row) => [$this->longLabel($row['label'], $bucket), number_format((int) $row['count'])], $series)],
            'summary' => implode(', ', array_map(fn ($column) => $column['title'], $columns))];
    }

    /**
     * Horizontal bars ranked by value. Each row is ['name' => string, 'value' => int|string, 'display' => string];
     * peso amounts arrive as decimal strings and are only used here for bar length.
     */
    public function bars(array $rows, string $leaderPhrase): ?array
    {
        if ($rows === []) {
            return null;
        }
        $max = max(array_map(fn ($row) => (float) $row['value'], $rows));
        if ($max <= 0) {
            return null;
        }

        $bars = [];
        foreach (array_values($rows) as $index => $row) {
            $width = 300 * (float) $row['value'] / $max;
            $name = (string) $row['name'];
            $bars[] = [
                'y' => 20 + $index * 46, 'width' => round(max($width, 2), 1), 'leader' => (float) $row['value'] === $max,
                'name' => mb_strimwidth($name, 0, 24, '…'), 'fullName' => $name, 'display' => $row['display'],
                'title' => $name.': '.$row['display'], 'delay' => $index * 80,
            ];
        }
        $leaders = array_values(array_filter($bars, fn ($bar) => $bar['leader']));
        $title = count($leaders) === 1
            ? $leaders[0]['fullName'].' '.$leaderPhrase
            : $leaders[0]['fullName'].' and '.(count($leaders) === 2 ? $leaders[1]['fullName'] : (count($leaders) - 1).' others').' are tied at the top';

        return ['title' => $title, 'bars' => $bars, 'height' => 24 + count($bars) * 46,
            'table' => ['headers' => ['Service', 'Total'], 'rows' => array_map(fn ($bar) => [$bar['fullName'], $bar['display']], $bars)],
            'summary' => implode(', ', array_map(fn ($bar) => $bar['title'], $bars))];
    }

    /** Most requested services (ReservationReports' top five). */
    public function requestServices(iterable $services): ?array
    {
        $rows = [];
        foreach ($services as $service) {
            $total = (int) $service->total;
            $rows[] = ['name' => $service->name, 'value' => $total, 'display' => $total.' '.($total === 1 ? 'request' : 'requests')];
        }

        return $this->bars($rows, 'is the most requested service');
    }

    /** Collections by service (CollectionReports' ranking, peso amounts). */
    public function collectionServices(array $ranking): ?array
    {
        return $this->bars(array_map(fn ($row) => ['name' => $row['name'], 'value' => $row['amount'],
            'display' => ServiceFee::format($row['amount'])], $ranking), 'brought in the most');
    }

    /** Recorded events by service (RecordedEventReports' ranking). */
    public function eventServices(array $ranking, string $noun, string $nounPlural): ?array
    {
        return $this->bars(array_map(fn ($row) => ['name' => $row['name'], 'value' => (int) $row['count'],
            'display' => $row['count'].' '.((int) $row['count'] === 1 ? $noun : $nounPlural)], $ranking), 'had the most '.$nounPlural);
    }

    /** Status donut for the submitted requests. $counts is keyed by status value. */
    public function donut(array $counts, int $total): ?array
    {
        if ($total === 0) {
            return null;
        }

        $segments = [];
        $offset = 0.0;
        $index = 0;
        foreach (self::STATUS_COLOURS as $value => $colour) {
            $count = (int) ($counts[$value] ?? 0);
            $share = 100 * $count / $total;
            $segments[] = [
                'label' => ReservationStatus::from($value)->label(), 'count' => $count, 'colour' => $colour,
                'percent' => (int) round($share), 'dash' => sprintf('%.2f %.2f', max($share - .6, 0), 100 - max($share - .6, 0)),
                'offset' => sprintf('%.2f', -$offset), 'delay' => $index++ * 90, 'draw' => $count > 0,
            ];
            $offset += $share;
        }
        $largest = collect($segments)->sortByDesc('count')->first();
        $title = $largest['percent'] === 100
            ? 'All of these requests are '.$largest['label']
            : $largest['percent'].'% of these requests are '.$largest['label'];

        return ['title' => $title, 'segments' => $segments, 'total' => $total,
            'table' => ['headers' => ['Status', 'Requests', 'Share'],
                'rows' => array_map(fn ($segment) => [$segment['label'], number_format($segment['count']), $segment['percent'].'%'], $segments)],
            'summary' => implode(', ', array_map(fn ($segment) => $segment['label'].' '.$segment['count'], $segments))];
    }

    /** Collections line: peso amounts per bucket, with the area under the line. */
    public function line(array $series, string $bucket, string $total, int $payments): ?array
    {
        $amounts = array_map(fn ($row) => (float) $row['amount'], $series);
        $peak = $amounts === [] ? 0 : max($amounts);
        if ($peak <= 0) {
            return null;
        }

        [$top, $ticks] = $this->scale($peak);
        $count = count($series);
        $step = $count > 1 ? 482 / ($count - 1) : 0;
        $every = (int) ceil($count / 8);
        $points = [];
        foreach ($series as $index => $row) {
            $x = $count > 1 ? 58 + $step * $index : 299;
            $y = 226 - 200 * (float) $row['amount'] / $top;
            $points[] = [
                'x' => round($x, 1), 'y' => round($y, 1), 'peak' => (float) $row['amount'] === $peak,
                'label' => $this->shortLabel($row['label'], $bucket), 'showLabel' => $index % $every === 0,
                'title' => $this->longLabel($row['label'], $bucket).': '.ServiceFee::format($row['amount']),
            ];
        }
        $path = implode(' ', array_map(fn ($point, $index) => ($index === 0 ? 'M' : 'L').$point['x'].' '.$point['y'], $points, array_keys($points)));
        $peakPoint = collect($points)->firstWhere('peak', true);
        $peakRow = $series[array_search($peak, $amounts, true)];

        return [
            'title' => ServiceFee::format($total).' collected from '.$payments.' '.($payments === 1 ? 'payment' : 'payments')
                .'; highest on '.$this->longLabel($peakRow['label'], $bucket),
            'points' => $points, 'path' => $path, 'gradient' => 'chart-area-'.substr(md5($path), 0, 8), 'area' => $path.' L'.end($points)['x'].' 226 L'.$points[0]['x'].' 226 Z',
            'peak' => ['x' => $peakPoint['x'], 'y' => max(round($peakPoint['y'] - 14, 1), 14), 'display' => ServiceFee::format($peakRow['amount'])],
            'ticks' => array_map(fn ($tick) => ['y' => round(226 - 200 * $tick / $top, 1), 'label' => '₱'.number_format($tick)], $ticks),
            'axis' => ['x' => ucfirst(self::BUCKET_NOUNS[$bucket]).' (Philippine time)', 'y' => 'Amount collected'],
            'table' => ['headers' => [ucfirst(self::BUCKET_NOUNS[$bucket]), 'Amount collected', 'Payments'],
                'rows' => array_map(fn ($row) => [$this->longLabel($row['label'], $bucket), ServiceFee::format($row['amount']), number_format((int) ($row['count'] ?? 0))], $series)],
            'summary' => implode(', ', array_map(fn ($point) => $point['title'], $points)),
        ];
    }

    /** A bucket key ("2026-11", "2026-12-08") in words, as the chart titles use it. */
    public function bucketLabel(string $label, string $bucket): string
    {
        return $this->longLabel($label, $bucket);
    }

    /** A rounded axis top and four even steps (0, a, 2a, 3a, 4a). */
    private function scale(float $peak): array
    {
        $raw = $peak / 4;
        $magnitude = 10 ** floor(log10(max($raw, 1)));
        $step = collect([1, 2, 5, 10])->map(fn ($factor) => $factor * $magnitude)->first(fn ($candidate) => $candidate >= $raw);
        $step = max(1, $step);

        return [$step * 4, array_map(fn ($i) => $step * $i, range(0, 4))];
    }

    private function moment(string $label, string $bucket): CarbonImmutable
    {
        return match ($bucket) {
            'hour' => CarbonImmutable::createFromFormat('Y-m-d H:i', $label, 'Asia/Manila'),
            'day' => CarbonImmutable::createFromFormat('!Y-m-d', $label, 'Asia/Manila'),
            'month' => CarbonImmutable::createFromFormat('!Y-m', $label, 'Asia/Manila'),
            default => CarbonImmutable::createFromFormat('!Y', $label, 'Asia/Manila'),
        };
    }

    private function shortLabel(string $label, string $bucket): string
    {
        return $this->moment($label, $bucket)->format(['hour' => 'g A', 'day' => 'M j', 'month' => 'M', 'year' => 'Y'][$bucket]);
    }

    private function longLabel(string $label, string $bucket): string
    {
        return $this->moment($label, $bucket)->format(['hour' => 'M j, g A', 'day' => 'M j', 'month' => 'F Y', 'year' => 'Y'][$bucket]);
    }
}
