<?php

namespace App\Services;

use App\Enums\ActivityCategory;
use App\Models\Reservation;
use App\Support\ActivityEvents;
use App\Support\SearchTerm;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Query ng Activity log: isang UNION ALL ng audit_logs at ng tables ng request, status, QR, certificate, check-in,
 * bayad at residency review. Pare-pareho ang columns ng bawat branch kaya ang database na ang nag-sort at nag-page ng
 * buong timeline (pinakabago muna), walang pinagsasama sa PHP. Hindi binubura ang kahit anong petsa; filters lang ang
 * nagpapaliit. Walang sinusulat.
 */
class ActivityFeed
{
    public const PER_PAGE = 25;

    /** Events na naka-save na ang target_id ay user account. */
    private const USER_TARGET_EVENTS = [...ActivityEvents::SECURITY, ActivityEvents::RESIDENCY_PROFILE_CHANGED,
        ActivityEvents::RESIDENCY_RESUBMITTED, ActivityEvents::RESIDENCY_MESSAGE_SENT, ActivityEvents::PAY_FIRST_CHANGED,
        'created_resident_account', 'updated_resident_account', 'deleted_resident_account'];

    /** Events na naka-save na ang target_id ay request. */
    private const REQUEST_TARGET_EVENTS = [ActivityEvents::CERTIFICATE_DOWNLOADED, ActivityEvents::CERTIFICATE_PRINTED,
        ActivityEvents::CERTIFICATE_VOIDED, ActivityEvents::PICKUP_DAY_CHANGED, ActivityEvents::REQUEST_MESSAGE_SENT, ActivityEvents::DETAILS_CORRECTED,
        ActivityEvents::CERTIFICATE_REPLACED, ActivityEvents::REQUEST_EDITED, ActivityEvents::PAYMENT_VOIDED];

    /**
     * $filters: category, actor (user id), resident (user id), search. $period: from/until sa UTC (hindi kasama ang
     * dulo) o null para sa lahat.
     */
    public function paginate(array $filters, ?array $period, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return $this->query($filters, $period)->paginate($perPage)->withQueryString();
    }

    /** Parehong rows at order, para sa CSV export. */
    public function query(array $filters, ?array $period): Builder
    {
        $union = null;
        foreach ($this->branches($filters['category'] ?? null) as $branch) {
            [$query, $time, $actor] = $branch;
            if ($period !== null) {
                $query->where($time, '>=', $period['from'])->where($time, '<', $period['until']);
            }
            if (filled($filters['actor'] ?? null)) {
                if ($actor === null) {
                    continue;
                }
                $query->where($actor, (int) $filters['actor']);
            }
            $union = $union ? $union->unionAll($query) : $query;
        }
        // Lahat ng branch ay natanggal ng filter (halimbawa "System" actions ng isang admin): empty result, parehong
        // columns.
        $union ??= $this->branches(null)[0][0]->whereRaw('1 = 0');

        $query = DB::query()->fromSub($union, 'activity')
            ->leftJoin('reservations as r', 'r.id', '=', 'activity.reservation_id')
            ->leftJoin('users as subject', DB::raw('COALESCE(r.user_id, activity.subject_id)'), '=', 'subject.id')
            ->leftJoin('services as svc', 'svc.id', '=', 'r.service_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'activity.actor_id')
            ->whereNotNull('activity.occurred_at')
            ->select('activity.*', 'actor.name as actor_name', 'actor.role as actor_role', 'subject.id as subject_user_id',
                'subject.role as subject_role', 'svc.name as service_name')
            // Ginagamit ng request ang pangalan ng resident na naka-save nung ipinasa ito.
            ->selectRaw('COALESCE('.Reservation::snapshotResidentNameSql('r').', subject.name) AS subject_name');
        if (filled($filters['resident'] ?? null)) {
            $query->where('subject.id', (int) $filters['resident']);
        }
        $search = SearchTerm::clean($filters['search'] ?? '');
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search) {
                SearchTerm::whereContains($query, ['actor.name', 'subject.name', Reservation::snapshotResidentNameSql('r'), 'svc.name', 'activity.ip_address'], $search, 'or');
                $events = $this->eventsLabelled($search);
                if ($events !== []) {
                    $query->orWhereIn('activity.event', $events);
                }
                if (($number = SearchTerm::requestNumber($search)) !== null) {
                    $query->orWhere('activity.reservation_id', $number);
                }
            });
        }

        return $query->orderByDesc('activity.occurred_at')->orderByDesc('activity.priority')
            ->orderByDesc('activity.source')->orderByDesc('activity.source_id');
    }

    /** @return list<array{0: Builder, 1: string, 2: ?string}> query, time column, actor column (null: system only) */
    private function branches(?string $category): array
    {
        // Naka-save bilang Cancelled na may fixed note ang "Close without release"; pinapangalanan ito ng log at
        // ipinapakita ang reason ni admin.
        $closure = "h.to_status = 'cancelled' AND h.from_status = 'ready_for_pickup' AND h.notes = '".ReservationFollowups::CLOSED_WITHOUT_RELEASE."'";
        $reopened = "h.from_status IN ('cancelled', 'rejected')";
        $userTargets = $this->list(self::USER_TARGET_EVENTS);
        $requestTargets = $this->list(self::REQUEST_TARGET_EVENTS);
        $none = 'NULL AS from_status, NULL AS to_status, NULL AS note, NULL AS amount, NULL AS ip_address, NULL AS user_agent, NULL AS old_values, NULL AS new_values';
        $branches = [
            [ActivityCategory::Requests, DB::table('reservations as s')->selectRaw("'request' AS source, s.id AS source_id, s.created_at AS occurred_at, 'requests' AS category, 'request_submitted' AS event, 10 AS priority, s.user_id AS actor_id, s.user_id AS subject_id, s.id AS reservation_id, s.id AS target_id, $none"), 's.created_at', 's.user_id'],
            [null, DB::table('reservation_status_histories as h')->selectRaw("'status' AS source, h.id AS source_id, h.changed_at AS occurred_at, CASE WHEN h.to_status = 'completed' THEN 'pickup' ELSE 'requests' END AS category, CASE WHEN $reopened THEN 'request_reopened' ELSE 'status_changed' END AS event, CASE h.to_status WHEN 'pending' THEN 15 WHEN 'under_review' THEN 20 WHEN 'approved' THEN 30 WHEN 'ready_for_pickup' THEN 60 WHEN 'completed' THEN 90 ELSE 25 END AS priority, h.changed_by AS actor_id, NULL AS subject_id, h.reservation_id, h.reservation_id AS target_id, h.from_status, CASE WHEN $closure THEN 'closed_without_release' ELSE h.to_status END AS to_status, CASE WHEN $closure THEN h.resident_message ELSE h.notes END AS note, NULL AS amount, NULL AS ip_address, NULL AS user_agent, NULL AS old_values, NULL AS new_values"), 'h.changed_at', 'h.changed_by'],
            [ActivityCategory::Pickup, DB::table('qr_tickets as q')->selectRaw("'qr' AS source, q.id AS source_id, q.generated_at AS occurred_at, 'pickup' AS category, 'qr_issued' AS event, 40 AS priority, NULL AS actor_id, NULL AS subject_id, q.reservation_id, q.reservation_id AS target_id, $none"), 'q.generated_at', null],
            [ActivityCategory::Certificates, DB::table('reservation_documents as d')->selectRaw("'document' AS source, d.id AS source_id, d.generated_at AS occurred_at, 'certificates' AS category, 'certificate_generated' AS event, 50 AS priority, d.generated_by AS actor_id, NULL AS subject_id, d.reservation_id, d.reservation_id AS target_id, $none"), 'd.generated_at', 'd.generated_by'],
            [ActivityCategory::Pickup, DB::table('checkin_logs as c')->where('c.verification_result', 'checked_in')->whereNotNull('c.reservation_id')
                ->selectRaw("'checkin' AS source, c.id AS source_id, c.verified_at AS occurred_at, 'pickup' AS category, 'checked_in' AS event, 70 AS priority, c.verified_by AS actor_id, NULL AS subject_id, c.reservation_id, c.reservation_id AS target_id, $none"), 'c.verified_at', 'c.verified_by'],
            [ActivityCategory::Payments, DB::table('reservation_payments as p')->selectRaw("'payment' AS source, p.id AS source_id, p.paid_at AS occurred_at, 'payments' AS category, 'payment_recorded' AS event, 80 AS priority, p.recorded_by AS actor_id, NULL AS subject_id, p.reservation_id, p.reservation_id AS target_id, NULL AS from_status, NULL AS to_status, NULL AS note, p.amount, NULL AS ip_address, NULL AS user_agent, NULL AS old_values, NULL AS new_values"), 'p.paid_at', 'p.recorded_by'],
            [ActivityCategory::Accounts, DB::table('residency_reviews as rr')->selectRaw("'residency' AS source, rr.id AS source_id, rr.reviewed_at AS occurred_at, 'accounts' AS category, 'residency_reviewed' AS event, 20 AS priority, rr.reviewed_by AS actor_id, rr.user_id AS subject_id, NULL AS reservation_id, rr.user_id AS target_id, rr.from_status, rr.to_status, rr.resident_message AS note, NULL AS amount, NULL AS ip_address, NULL AS user_agent, NULL AS old_values, NULL AS new_values"), 'rr.reviewed_at', 'rr.reviewed_by'],
            [null, DB::table('audit_logs as a')->selectRaw("'audit' AS source, a.id AS source_id, a.created_at AS occurred_at, a.category, a.action AS event, 50 AS priority, a.user_id AS actor_id, CASE WHEN a.action IN ($userTargets) THEN a.target_id END AS subject_id, CASE WHEN a.action IN ($requestTargets) THEN a.target_id END AS reservation_id, a.target_id, NULL AS from_status, NULL AS to_status, NULL AS note, NULL AS amount, a.ip_address, a.user_agent, a.old_values, a.new_values"), 'a.created_at', 'a.user_id'],
        ];

        $kept = [];
        foreach ($branches as [$static, $query, $time, $actor]) {
            if ($category !== null) {
                if ($static !== null && $static->value !== $category) {
                    continue;
                }
                if ($time === 'h.changed_at') {
                    if (! in_array($category, [ActivityCategory::Requests->value, ActivityCategory::Pickup->value], true)) {
                        continue;
                    }
                    $category === ActivityCategory::Pickup->value ? $query->where('h.to_status', 'completed') : $query->where('h.to_status', '!=', 'completed');
                }
                if ($time === 'a.created_at') {
                    $query->where('a.category', $category);
                }
            }
            $kept[] = [$query, $time, $actor];
        }

        return $kept;
    }

    /** Mga event na may label na naglalaman ng hinahanap, para mahanap ng "failed sign-in". */
    private function eventsLabelled(string $search): array
    {
        $events = [...ActivityEvents::SECURITY, ActivityEvents::UNVERIFIED_CLEANUP, ActivityEvents::CSV_EXPORTED, ActivityEvents::CERTIFICATE_DOWNLOADED,
            ActivityEvents::OFFICE_HOURS_SYNCED, ActivityEvents::RESIDENCY_PROFILE_CHANGED, ActivityEvents::REQUEST_SUBMITTED,
            ActivityEvents::STATUS_CHANGED, ActivityEvents::REQUEST_REOPENED, ActivityEvents::CERTIFICATE_PRINTED, ActivityEvents::CERTIFICATE_VOIDED,
            ActivityEvents::DETAILS_CORRECTED, ActivityEvents::CERTIFICATE_REPLACED, ActivityEvents::REQUEST_EDITED, ActivityEvents::PAYMENT_VOIDED,
            ActivityEvents::PICKUP_DAY_CHANGED, ActivityEvents::PAY_FIRST_CHANGED, ActivityEvents::QR_ISSUED, ActivityEvents::CHECKED_IN, ActivityEvents::PAYMENT_RECORDED,
            ActivityEvents::CERTIFICATE_GENERATED, ActivityEvents::RESIDENCY_REVIEWED,
            ActivityEvents::RESIDENCY_RESUBMITTED, ActivityEvents::REQUEST_MESSAGE_SENT, ActivityEvents::RESIDENCY_MESSAGE_SENT];
        foreach (['created', 'updated', 'deleted'] as $operation) {
            $events[] = $operation.'_resident_account';
            foreach (array_keys(ActivityEvents::SETTING_KINDS) as $kind) {
                $events[] = $operation.'_'.$kind;
            }
        }

        return array_values(array_filter($events, fn (string $event) => mb_stripos(ActivityEvents::label($event), $search) !== false));
    }

    private function list(array $values): string
    {
        return implode(', ', array_map(function (string $value) {
            if (! preg_match('/\A[a-z_]+\z/', $value)) {
                throw new \LogicException('Unsafe activity event name.');
            }

            return "'".$value."'";
        }, $values));
    }
}
