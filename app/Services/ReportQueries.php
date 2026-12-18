<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\CheckinLog;
use App\Models\Reservation;
use App\Models\ReservationDocument;
use App\Models\ReservationPayment;
use App\Models\ReservationStatusHistory;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Shared na queries at ligtas na columns para sa report pages at CSV exports. Kasama lahat ng naka-record na request,
 * bayad, check-in at document sa period.
 */
class ReportQueries
{
    /** Lumalabas kapag hindi nagtutugma ang sariling totals ng report; walang totals na ipapakita imbes na mali. */
    public const RECONCILIATION_FAILED = 'The report totals could not be double-checked, so none are shown. No records were changed. Contact the system administrator.';

    /** Query: base ng report ayon sa klase at period. */
    public function build(string $kind, array $period): array
    {
        if ($kind === 'reservations') {
            $base = Reservation::where('reservations.created_at', '>=', $period['from'])->where('reservations.created_at', '<', $period['until']);

            return compact('base') + ['valid' => clone $base, 'invalid' => null,
                'time' => 'reservations.created_at', 'id' => 'reservations.id'];
        }
        if ($kind === 'collections') {
            // Na-record nang mali ang void na bayad, kaya hindi kasama sa kahit anong bahagi.
            $base = ReservationPayment::valid()->where('reservation_payments.paid_at', '>=', $period['from'])->where('reservation_payments.paid_at', '<', $period['until']);
            $valid = (clone $base)->consistent();
            $invalid = (clone $base)->whereNotIn('reservation_payments.id', ReservationPayment::consistent()->select('id'));

            return compact('base', 'valid', 'invalid') + ['time' => 'reservation_payments.paid_at', 'id' => 'reservation_payments.id'];
        }
        if (! in_array($kind, ['checkins', 'documents'], true)) {
            throw new \InvalidArgumentException('Unknown report kind.');
        }
        $documents = $kind === 'documents';
        $table = $documents ? 'reservation_documents' : 'checkin_logs';
        $time = $documents ? 'generated_at' : 'verified_at';
        $base = DB::table($table.' as event')->where('event.'.$time, '>=', $period['from'])
            ->where('event.'.$time, '<', $period['until']);
        if (! $documents) {
            $base->where('event.verification_result', CheckinLog::ARRIVAL);
        }
        // Dahil sa left join, nakikita pa rin bilang warning ang record na walang request.
        $base->leftJoin('reservations as r', 'r.id', '=', 'event.reservation_id')
            ->leftJoin('services as s', 's.id', '=', 'r.service_id')
            ->leftJoin('users as resident', 'resident.id', '=', 'r.user_id')
            ->leftJoin('schedules as schedule', 'schedule.id', '=', 'r.schedule_id');
        $validity = 'r.id IS NOT NULL AND s.id IS NOT NULL AND resident.id IS NOT NULL AND schedule.id IS NOT NULL';
        if ($documents) {
            $hex = DB::getDriverName() === 'sqlite'
                ? "event.content_hash NOT GLOB '*[^0-9a-f]*' AND event.template_revision NOT GLOB '*[^0-9a-f]*'"
                : "BINARY event.content_hash NOT REGEXP '[^0-9a-f]' AND BINARY event.template_revision NOT REGEXP '[^0-9a-f]'";
            $path = DB::getDriverName() === 'sqlite'
                ? "substr(event.stored_path, 1, length('reservation-documents/' || event.reservation_id || '/')) = ('reservation-documents/' || event.reservation_id || '/') AND substr(event.stored_path, -4) = '.pdf' AND length(event.stored_path) = length('reservation-documents/' || event.reservation_id || '/') + 44 AND substr(event.stored_path, -44, 40) NOT GLOB '*[^A-Za-z0-9]*'"
                : "BINARY event.stored_path REGEXP CONCAT('^reservation-documents/', event.reservation_id, '/[A-Za-z0-9]{40}[.]pdf$') AND length(event.stored_path) = length(CONCAT('reservation-documents/', event.reservation_id, '/')) + 44";
            $mime = DB::getDriverName() === 'sqlite' ? "event.mime_type = 'application/pdf'" : "BINARY event.mime_type = 'application/pdf'";
            $validity .= " AND ($mime) AND event.file_size > 0 AND event.template_version >= 1"
                ." AND length(event.content_hash) = 64 AND length(event.template_revision) = 64 AND ($hex) AND ($path)"
                .' AND length(trim(event.template_filename)) > 0 AND length(trim(event.original_filename)) > 0';

        }
        // Hinihiwalay ng CASE ang FALSE at NULL metadata papunta sa warnings.
        $partition = "CASE WHEN $validity THEN 1 ELSE 0 END";
        $valid = (clone $base)->whereRaw("($partition) = 1");
        $invalid = (clone $base)->whereRaw("($partition) = 0");

        return compact('base', 'valid', 'invalid') + ['time' => 'event.'.$time, 'id' => 'event.id'];
    }

    /** Query: bilang ng requests bawat status. */
    public function reservationCounts(Builder $base): array
    {
        $grouped = (clone $base)->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $counts = [];
        foreach (ReservationStatus::cases() as $status) {
            $counts[$status->value] = (int) ($grouped[$status->value] ?? 0);
        }
        if (count(array_diff(array_keys($grouped->all()), array_keys($counts))) > 0) {
            throw new RuntimeException(self::RECONCILIATION_FAILED);
        }

        return $counts;
    }

    /**
     * Ano ang nangyari sa period, kahit kailan ipinasa ang request. Binibilang ang bawat figure sa araw ng event, kaya
     * ang request na na-missed, na-reopen at na-release ay may isa sa bawat isa. Iisang query para sa lahat.
     *
     * @return array<string, int>
     */
    public function events(array $period): array
    {
        $events = [
            'printed' => ReservationDocument::printedIn($period),
            'released' => ReservationStatusHistory::released()->changedIn($period),
            'payments' => $this->build('collections', $period)['valid'],
            'day_changed' => AuditLog::pickupDayChangesIn($period),
            'missed' => ReservationStatusHistory::missed()->changedIn($period),
            'reopened' => ReservationStatusHistory::reopened()->changedIn($period),
            'voided' => ReservationDocument::printoutsVoidedIn($period),
        ];
        $query = DB::query();
        foreach ($events as $name => $event) {
            $query->selectSub($event->selectRaw('COUNT(*)'), $name);
        }

        return array_map('intval', (array) $query->first());
    }

    /** Ligtas na columns para sa listahan ng report. */
    public function details(string $kind, Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        if ($kind === 'reservations') {
            return (clone $query)->select('reservations.id', 'reservations.user_id', 'reservations.service_id', 'reservations.created_at', 'reservations.status', 'reservations.resident_snapshot')->withReleaseClosure()->with(['user:id,name', 'service:id,name']);
        }
        if ($kind === 'collections') {
            return (clone $query)->select('reservation_payments.id', 'reservation_payments.reservation_id', 'reservation_payments.amount', 'reservation_payments.paid_at', 'reservation_payments.recorded_by')
                ->with(['reservation' => fn ($reservation) => $reservation->select(['id', 'user_id', 'service_id', 'resident_snapshot'])->withReleaseClosure(), 'reservation.user:id,name', 'reservation.service:id,name', 'recorder:id,name']);
        }
        [$time, $actor] = match ($kind) {
            'checkins' => ['verified_at', 'verified_by'], 'documents' => ['generated_at', 'generated_by'],
            default => throw new \InvalidArgumentException('Unknown report kind.'),
        };

        return (clone $query)->leftJoin('users as actor', 'actor.id', '=', 'event.'.$actor)
            ->select('event.id', 'event.reservation_id', 'event.'.$time.' as occurred_at',
                // Pangalan na naka-save sa request, gaya ng ibang lugar na nagpapakita nito.
                DB::raw('COALESCE('.Reservation::snapshotResidentNameSql('r').', resident.name) AS resident_name'), 's.name as service_name', 'actor.name as actor_name')
            ->when($kind === 'documents', fn (QueryBuilder $documents) => $documents->addSelect('event.voided_at'));
    }

    /** SQL ng total na pera. */
    public function sumExpression(): string
    {
        return DB::getDriverName() === 'sqlite'
            ? 'COALESCE(SUM(CAST(ROUND(reservation_payments.amount * 100) AS INTEGER)), 0)'
            : 'COALESCE(SUM(reservation_payments.amount), 0)';
    }

    /** Format ng pera na eksaktong decimal. */
    public function amount(mixed $value): string
    {
        $amount = BigDecimal::of((string) $value);

        return (string) (DB::getDriverName() === 'sqlite' ? $amount->dividedBy(100, 2) : $amount->toScale(2));
    }
}
