<?php

namespace App\Services;

use App\Support\SpreadsheetCell;
use App\View\Presenters\ActivityEntryPresenter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV ng Activity log: parehong filters at order ng page, 500 rows bawat batch sa loob ng isang read transaction, UTF-8
 * na may BOM para maayos sa Excel, Manila time, ligtas sa formula ang cells.
 */
class ActivityLogCsv
{
    public const HEADERS = ['When (Asia/Manila)', 'Category', 'Event', 'By', 'Role', 'Target', 'Summary', 'Details', 'IP address', 'Device', 'Note'];

    /** Natatanggap ng $finished ang bilang ng rows na naisulat, pagkatapos ng huli. */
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
