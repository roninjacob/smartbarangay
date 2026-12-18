<?php

namespace App\Console\Commands;

use App\Services\CollectionReports;
use App\Services\RecordedEventReports;
use App\Services\ReportQueries;
use App\Services\ReservationReports;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/** Command para i-check kung kumpleto ang tables at columns na kailangan ng reports. */
class CheckReporting extends Command
{
    protected $signature = 'smartbarangay:reporting-check
        {--start= : First Philippine calendar date (YYYY-MM-DD)}
        {--end= : Last Philippine calendar date, inclusive (YYYY-MM-DD)}';

    protected $description = 'Read-only reporting schema and reconciliation diagnostics (no private data output)';

    /** Sinusubukan ang bawat report query at sinasabi lang kung pasado o hindi. */
    public function handle(): int
    {
        $dates = ['start' => $this->option('start'), 'end' => $this->option('end')];
        $custom = $dates['start'] !== null || $dates['end'] !== null;
        if ($custom && Validator::make($dates, [
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ])->fails()) {
            $this->error('invalid_period: supply both --start and --end as ordered YYYY-MM-DD dates.');

            return self::FAILURE;
        }

        $filters = $custom ? ['period' => 'custom', ...$dates] : ['period' => 'month'];
        $period = app(ReservationReports::class)->period($filters);
        $this->line('Read-only checks; no data repair is performed. All records are included.');
        $this->line('Configuration cache: '.(app()->configurationIsCached() ? 'cached' : 'not cached'));
        $this->line('Period (Asia/Manila): '.$period['start']->toDateString().' through '.$period['end']->toDateString());

        try {
            // Ito ang mga column na binabasa ng report queries. Hindi ito migration.
            $required = [
                'reservations' => ['id', 'user_id', 'service_id', 'schedule_id', 'created_at', 'status', 'fee_snapshot'],
                'users' => ['id', 'name'], 'services' => ['id', 'name'], 'schedules' => ['id'],
                'reservation_payments' => ['id', 'reservation_id', 'amount', 'paid_at', 'recorded_by', 'voided_at'],
                'checkin_logs' => ['id', 'reservation_id', 'verification_result', 'verified_at', 'verified_by'],
                'reservation_documents' => ['id', 'reservation_id', 'generated_at', 'generated_by', 'mime_type',
                    'stored_path', 'file_size', 'template_version', 'content_hash', 'template_revision',
                    'template_filename', 'original_filename', 'printed_at', 'voided_at'],
                'reservation_status_histories' => ['reservation_id', 'from_status', 'to_status', 'notes', 'changed_at'],
                'audit_logs' => ['action', 'created_at'],
            ];
            foreach ($required as $table => $columns) {
                if (! Schema::hasTable($table) || ! Schema::hasColumns($table, $columns)) {
                    $this->error('schema_missing: '.$table.' (review migrate:status; do not migrate blindly).');

                    return self::FAILURE;
                }
            }
            $this->info('Schema: PASS');

            return DB::transaction(function () use ($filters, $period) {
                $failed = false;
                foreach (['reservations', 'collections', 'checkins', 'documents'] as $kind) {
                    try {
                        $data = match ($kind) {
                            'reservations' => app(ReservationReports::class)->data($filters, $period),
                            'collections' => app(CollectionReports::class)->data($filters, $period),
                            default => app(RecordedEventReports::class)->data($kind, $filters, $period),
                        };
                        // Sinusubukan din ang integrity table at ang financial na pagtutugma nito.
                        if ($kind === 'collections') {
                            app(CollectionReports::class)->data([...$filters, 'view' => 'integrity'], $period);
                        }
                        $this->info($kind.': PASS');
                        if (($data['integrity_count'] ?? $data['issues'] ?? 0) > 0) {
                            $this->warn($kind.': period-bound data-quality issues exist; excluded from valid totals.');
                        }
                    } catch (RuntimeException $exception) {
                        $reason = $exception->getMessage() === ReportQueries::RECONCILIATION_FAILED
                            ? 'reconciliation_failed' : 'query_failed';
                        $this->error($kind.': '.$reason.' (no data changed).');
                        $failed = true;
                    }
                }

                return $failed ? self::FAILURE : self::SUCCESS;
            });
        } catch (Throwable) {
            // Huwag kailanman ipakita ang SQL, connection details, laman ng row o exception message.
            $this->error('database_or_schema_check_failed: verify database connectivity and schema privately.');
        }

        return self::FAILURE;
    }
}
