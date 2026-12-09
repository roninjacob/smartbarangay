<?php

namespace App\Services;

use App\Support\SpreadsheetCell;
use App\View\Presenters\ActivityEntryPresenter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Activity log as CSV: exactly the page's filters and order, streamed 500 rows at a time inside one read
 * transaction, UTF-8 with a BOM so Excel opens it correctly, Manila time, formula-safe cells.
 */
class ActivityLogCsv
{
    public const HEADERS = ['When (Asia/Manila)', 'Category', 'Event', 'By', 'Role', 'Target', 'Summary', 'Details', 'IP address', 'Device', 'Note'];

    /** $finished receives the number of rows written, after the last one. */
    public function download(Builder $query, string $filename, callable $finished): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $finished) {
            $written = 0;
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, self::HEADERS, ',', '"', '', "\r\n");
            DB::transaction(function () use ($query, $output, &$written) {
                $query->chunk(500, function ($rows) use ($output, &$written) {
                    foreach ($rows as $row) {
                        fputcsv($output, array_map(SpreadsheetCell::text(...), $this->row(ActivityEntryPresenter::make($row))), ',', '"', '', "\r\n");
                        $written++;
                    }
                    flush();
                });
            });
            fclose($output);
            $finished($written);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function row(array $entry): array
    {
        $details = implode('; ', array_map(fn (array $detail) => $detail['field'].': '
            .($detail['old'] !== null ? $detail['old'].' → ' : '').($detail['new'] ?? '(removed)'), $entry['details']));

        return [$entry['time']?->format('Y-m-d H:i:s') ?? '', $entry['category']->label(), $entry['label'], $entry['actor']['name'],
            $entry['actor']['role'] ?? '', $entry['target']['label'] ?? '', $entry['summary'], $details,
            $entry['ip'] ?? '', $entry['device'] ?? '', $entry['note'] ?? ''];
    }
}
