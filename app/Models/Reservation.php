<?php

namespace App\Models;

use App\Enums\PickupResponse;
use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Services\ReservationFollowups;
use App\Support\SearchTerm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Ang request ng resident para sa isang document: service, schedule, status, bayad, QR at certificate. */
class Reservation extends Model
{
    /** Follow-up filters ng admin list (scopeFollowup) at ang labels nila. */
    public const FOLLOWUPS = [
        'awaiting_review' => 'Waiting for review',
        'cancellation' => 'Cancellation requests',
        'past_appointment' => 'Past appointment / no arrival',
        'past_not_reviewed' => 'Past appointment, not reviewed',
        'past_not_ready' => 'Past appointment, not ready',
        'pickup_unfinished' => 'Checked in, pickup not finished',
        'prepare' => 'Approved, appointment today or tomorrow',
        'payment_check' => 'Payment needs checking',
        'today' => 'Appointments today',
        'missed' => 'Recorded missed appointments',
        'rejected_resident' => 'Active requests of rejected residents',
        'deactivated_resident' => 'Active requests of deactivated residents',
    ];

    /**
     * Ang booking na ginawa nang mas maikli sa ganitong oras bago ang session ay confirmed na agad, hindi na
     * tinatanong.
     */
    public const RECENT_BOOKING_HOURS = 24;

    protected $fillable = [
        'user_id',
        'service_id',
        'schedule_id',
        'purpose',
        'status',
        'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'fee_snapshot' => 'decimal:2',
            'resident_snapshot' => 'array',
            'document_template_snapshot' => 'array',
            'appointment_date' => 'date',
            'requirements_snapshotted_at' => 'datetime',
            'pickup_response' => PickupResponse::class,
            'pickup_responded_at' => 'immutable_datetime',
            'pickup_date' => 'date',
            'pickup_changed_at' => 'immutable_datetime',
            'correction_requested_at' => 'immutable_datetime',
            'corrected_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Reservation $reservation) {
            if ($reservation->isDirty(['appointment_date', 'appointment_start_time', 'appointment_end_time', 'requirements_snapshotted_at'])) {
                throw new LogicException('Reservation history snapshots cannot be changed.');
            }
        });
    }

    public function hasAppointmentSnapshot(): bool
    {
        return $this->appointment_date !== null && $this->appointment_start_time !== null && $this->appointment_end_time !== null;
    }

    public function getAppointmentAttribute(): Schedule
    {
        return $this->hasAppointmentSnapshot()
            ? new Schedule(['date' => $this->appointment_date, 'start_time' => $this->appointment_start_time, 'end_time' => $this->appointment_end_time])
            : $this->schedule;
    }

    public function requirementSnapshots(): HasMany
    {
        return $this->hasMany(ReservationRequirement::class)->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** Mga file na gamit ngayon. Naka-record pa rin ang napalitan (replacedAttachments). */
    public function attachments(): HasMany
    {
        return $this->hasMany(ReservationAttachment::class)->whereNull('replaced_at');
    }

    /** Lahat ng file na naipasa sa request, para sa private download. */
    public function submittedFiles(): HasMany
    {
        return $this->hasMany(ReservationAttachment::class);
    }

    public function replacedAttachments(): HasMany
    {
        return $this->hasMany(ReservationAttachment::class)->whereNotNull('replaced_at')->orderByDesc('id');
    }

    public function documentAnswers(): HasMany
    {
        return $this->hasMany(ReservationDocumentAnswer::class);
    }

    /**
     * Ang certificate na gamit ngayon. Naka-record pa rin ang na-void (voidedDocuments) at puwedeng mag-print ng bago.
     */
    public function document(): HasOne
    {
        return $this->hasOne(ReservationDocument::class)->whereNull('voided_at');
    }

    public function voidedDocuments(): HasMany
    {
        return $this->hasMany(ReservationDocument::class)->whereNotNull('voided_at')->orderByDesc('id');
    }

    public function qrTicket(): HasOne
    {
        return $this->hasOne(QrTicket::class);
    }

    /** Ang bayad na binibilang. Naka-record pa rin ang na-void (voidedPayments) at puwedeng i-record ang tama. */
    public function payment(): HasOne
    {
        return $this->hasOne(ReservationPayment::class)->whereNull('voided_at');
    }

    public function voidedPayments(): HasMany
    {
        return $this->hasMany(ReservationPayment::class)->whereNotNull('voided_at')->orderByDesc('id');
    }

    public function cancellationRequests(): HasMany
    {
        return $this->hasMany(ReservationCancellationRequest::class)->orderByDesc('id');
    }

    public function attendanceReview(): HasOne
    {
        return $this->hasOne(ReservationAttendanceReview::class);
    }

    public function checkinLogs(): HasMany
    {
        return $this->hasMany(CheckinLog::class);
    }

    public function messageThread(): HasOne
    {
        return $this->hasOne(MessageThread::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ReservationStatusHistory::class);
    }

    /** Ang naka-record na pagdating ng resident (CheckInReservations). Hindi pa ito ang verified na scan lang. */
    public function arrival(): HasOne
    {
        return $this->hasOne(CheckinLog::class)->where('verification_result', CheckinLog::ARRIVAL);
    }

    /** Pangalan ng resident ayon sa naipasang request; account name ang gamit ng lumang request na walang snapshot. */
    public function getSubmittedNameAttribute(): string
    {
        $name = $this->resident_snapshot['resident_name'] ?? null;

        return is_string($name) && trim($name) !== '' ? $name : ($this->user?->name ?? 'Former account');
    }

    /** Kasalukuyang pangalan sa account kapag iba sa naipasa (lumalabas kay admin bilang "Now: ..."). */
    public function getRenamedToAttribute(): ?string
    {
        $current = $this->user?->name;

        return $current !== null && $current !== $this->submitted_name ? $current : null;
    }

    /** Simula ng appointment sa Manila time galing sa snapshot; null sa lumang request. */
    public function getAppointmentStartsAtAttribute(): ?CarbonImmutable
    {
        return $this->hasAppointmentSnapshot()
            ? CarbonImmutable::parse($this->appointment_date->format('Y-m-d').' '.$this->appointment_start_time, 'Asia/Manila') : null;
    }

    /** Tapos ng appointment sa Manila time; null sa lumang request dahil hindi mapapatunayan ang hindi pagdating. */
    public function getAppointmentEndsAtAttribute(): ?CarbonImmutable
    {
        return $this->hasAppointmentSnapshot()
            ? CarbonImmutable::parse($this->appointment_date->format('Y-m-d').' '.$this->appointment_end_time, 'Asia/Manila') : null;
    }

    /**
     * Sa ibang araw kukunin ng resident ang document. Note lang ito para sa office; hindi nagbabago ang booked na
     * session.
     */
    public function hasOtherPickupDay(): bool
    {
        return $this->pickup_date !== null;
    }

    /** Araw na inaasahang darating ang resident: ang ibang araw na pinili niya, o ang appointment. */
    public function getExpectedDateAttribute(): CarbonImmutable
    {
        return CarbonImmutable::parse(($this->pickup_date ?? $this->appointment->date)->toDateString(), 'Asia/Manila');
    }

    /**
     * Tapos ng inaasahang pagbisita: ang appointment, o buong ibang araw. Null sa lumang request na walang snapshot.
     */
    public function getVisitEndsAtAttribute(): ?CarbonImmutable
    {
        return $this->hasOtherPickupDay() ? $this->expected_date->endOfDay() : $this->appointment_ends_at;
    }

    /** Na-book nang mas maikli sa 24 oras bago ang session: kapipili lang niya kaya hindi na tinatanong ulit. */
    public function isRecentBooking(): bool
    {
        $appointment = $this->appointment;
        $start = CarbonImmutable::parse($appointment->date->toDateString().' '.$appointment->start_time, 'Asia/Manila');

        return $this->created_at !== null && $this->created_at->greaterThan($start->subHours(self::RECENT_BOOKING_HOURS));
    }

    /** Darating ang resident sa expected_date: sinabi niya, siya mismo ang pumili ng araw, o kaka-book lang niya. */
    public function isPickupConfirmed(): bool
    {
        return match ($this->pickup_response) {
            PickupResponse::Confirmed => true,
            PickupResponse::DayClosed => false,
            PickupResponse::CannotAttend => $this->hasOtherPickupDay(),
            null => $this->isRecentBooking(),
        };
    }

    /**
     * Oras ng appointment na nakikita ng residents: "Morning, 8:00 AM – 12:00 PM" kapag office-hours session, kung
     * hindi "9:00 AM – 10:00 AM".
     */
    public function getAppointmentTimeRangeAttribute(): string
    {
        return $this->appointment->timeLabel();
    }

    /** "Morning" o "Afternoon" kapag office-hours session ang appointment, kung hindi null. */
    public function getAppointmentSessionAttribute(): ?string
    {
        return $this->appointment->sessionName();
    }

    /** Pinakahuling history row na naglipat sa request sa status na ito. */
    public function latestHistoryTo(ReservationStatus $status, array $columns = ['*']): ?ReservationStatusHistory
    {
        return $this->statusHistories()->where('to_status', $status)->orderByDesc('changed_at')->orderByDesc('id')->first($columns);
    }

    /** True kapag naging Ready for Pickup bago matapos ang inaasahang pagbisita; doon lang puwedeng "missed". */
    public function wasReadyByAppointmentEnd(): bool
    {
        $end = $this->visit_ends_at;
        $readyAt = $this->firstReadyAt();

        return $end !== null && $readyAt !== null && $readyAt->lessThanOrEqualTo($end);
    }

    /** True kapag naging Ready for Pickup lang pagkatapos ng inaasahang pagbisita. */
    public function becameReadyAfterAppointment(): bool
    {
        $end = $this->visit_ends_at;

        return $this->status === ReservationStatus::ReadyForPickup && $end !== null && (bool) $this->firstReadyAt()?->greaterThan($end);
    }

    private function firstReadyAt(): ?CarbonImmutable
    {
        $readyAt = $this->statusHistories()->where('to_status', ReservationStatus::ReadyForPickup)->min('changed_at');

        return $readyAt === null ? null : CarbonImmutable::parse($readyAt, 'UTC');
    }

    /** History row ng "Close without release", o null kung hindi ganoon isinara. */
    public function releaseClosure(): ?ReservationStatusHistory
    {
        return $this->status === ReservationStatus::Cancelled
            ? $this->statusHistories()->releaseClosures()->orderByDesc('id')->first() : null;
    }

    /**
     * Ibang bukas na request ng parehong resident para sa parehong document. Isa lang ang puwedeng bukas, kaya
     * pinipigilan nito ang reopen.
     */
    public function otherOpenRequestForSameService(): ?self
    {
        return self::query()->where('user_id', $this->user_id)->where('service_id', $this->service_id)->whereKeyNot($this->id)->occupyingSlot()->first();
    }

    /**
     * Paano tinapos ng office ang request, o null kapag ang resident ang nag-cancel (kasama ang approved na
     * cancellation request).
     */
    public function officeClosure(): ?ReservationStatusHistory
    {
        if (! in_array($this->status, [ReservationStatus::Cancelled, ReservationStatus::Rejected], true)) {
            return null;
        }
        $last = $this->latestHistoryTo($this->status);

        return $this->status === ReservationStatus::Rejected || in_array($last?->notes, ReservationFollowups::OFFICE_ENDINGS, true) ? $last : null;
    }

    public function releasedWithin(int $days): bool
    {
        return $this->status === ReservationStatus::Completed
            && (bool) $this->latestHistoryTo(ReservationStatus::Completed)?->changed_at->greaterThanOrEqualTo(now()->subDays($days));
    }

    public function hasCertificateReplacedAfterRelease(): bool
    {
        $released = $this->latestHistoryTo(ReservationStatus::Completed)?->changed_at;

        return $released !== null && $this->voidedDocuments()->where('voided_at', '>=', $released)->exists();
    }

    /**
     * Ibinalik ng office ang request at hinihintay ang pag-ayos ng resident. Pending pa rin at hawak pa rin ang slot.
     */
    public function needsCorrection(): bool
    {
        return $this->status === ReservationStatus::Pending && $this->correction_requested_at !== null && $this->corrected_at === null;
    }

    /** Ano ang ipinapaayos ng office sa resident habang naghihintay. */
    public function correctionMessage(): ?string
    {
        return $this->needsCorrection() ? $this->latestHistoryTo(ReservationStatus::Pending, ['resident_message'])?->resident_message : null;
    }

    public function wasCorrected(): bool
    {
        return $this->status === ReservationStatus::Pending && $this->corrected_at !== null;
    }

    public function wasReopened(): bool
    {
        return $this->statusHistories()->reopened()->exists();
    }

    /** Dinadagdag ang closed_without_release (bool) sa bawat row para sa lists at reports. */
    public function scopeWithReleaseClosure(Builder $query): Builder
    {
        return $query->withExists(['statusHistories as closed_without_release' => fn (Builder $history) => $history->releaseClosures()]);
    }

    /**
     * Status history na nakikita ng resident: pang-admin lang ang notes maliban sa sariling cancel reason ng resident.
     * Minamarkahan ng office_cancelled ang "Cancel by office" o "Close without release" nang hindi pinapakita ang
     * notes.
     */
    public function residentVisibleHistories(User $resident): HasMany
    {
        return $this->statusHistories()->select(['id', 'reservation_id', 'from_status', 'to_status', 'changed_at', 'resident_message'])
            ->selectRaw('CASE WHEN to_status = ? AND changed_by = ? THEN notes ELSE NULL END AS cancellation_reason', [ReservationStatus::Cancelled->value, $resident->id])
            ->selectRaw('CASE WHEN to_status = ? AND notes IN (?, ?) THEN 1 ELSE 0 END AS office_cancelled', [ReservationStatus::Cancelled->value, ReservationFollowups::OFFICE_CANCELLED, ReservationFollowups::CLOSED_WITHOUT_RELEASE])
            ->orderBy('changed_at')->orderBy('id');
    }

    /** Query: bilang bawat status ng request query, kasama ang lahat ng status. */
    public static function countsByStatus(Builder $reservations): array
    {
        $totals = (clone $reservations)->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return collect(ReservationStatus::cases())->mapWithKeys(fn ($status) => [$status->value => (int) ($totals[$status->value] ?? 0)])->all();
    }

    /** Query: overview ng admin list, hindi apektado ng filters; galing sa history ang oras ng pag-complete. */
    public static function adminOverview(CarbonInterface $completedFrom, CarbonInterface $completedUntil): ?self
    {
        return self::query()->selectRaw(
            'COALESCE(SUM(CASE WHEN status IN (?, ?) AND NOT (status = ? AND correction_requested_at IS NOT NULL AND corrected_at IS NULL) THEN 1 ELSE 0 END), 0) AS needs_review,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS ready_for_pickup,
             COALESCE(SUM(CASE WHEN status = ? AND EXISTS (
                SELECT 1 FROM reservation_status_histories h WHERE h.reservation_id = reservations.id
                AND h.to_status = ? AND h.changed_at >= ? AND h.changed_at < ?
             ) THEN 1 ELSE 0 END), 0) AS completed_today',
            [ReservationStatus::Pending->value, ReservationStatus::UnderReview->value, ReservationStatus::Pending->value,
                ReservationStatus::ReadyForPickup->value, ReservationStatus::Completed->value,
                ReservationStatus::Completed->value, $completedFrom, $completedUntil]
        )->first();
    }

    /** Query: requests na ang slot ay nasa petsa sa range; kapag walang dulo, lahat ng susunod na petsa. */
    public function scopeOnScheduleDates(Builder $query, CarbonInterface $from, ?CarbonInterface $to = null): Builder
    {
        return $query->whereHas('schedule', fn (Builder $schedule) => $schedule->betweenDates($from->toDateString(), $to?->toDateString()));
    }

    /**
     * Query: active na requests ngayon o sa susunod na araw na inactive ang slot o sarado ang petsa. Hindi apektado ang
     * darating sa ibang araw.
     *
     * @param  list<string>  $closedDates  Y-m-d
     */
    public function scopeNeedingScheduleAction(Builder $query, CarbonInterface $today, array $closedDates): Builder
    {
        return $query->occupyingSlot()->whereNull('pickup_date')->whereHas('schedule', fn (Builder $schedule) => $schedule->betweenDates($today->toDateString(), null)
            ->where(fn (Builder $schedule) => $schedule->where('is_active', false)->orWhere(fn (Builder $closed) => $closed->onDates($closedDates))));
    }

    /**
     * Query: active na requests kasama lahat ng kailangan para malaman kung puwedeng i-cancel ng closed day, sa fixed
     * na order para sa lock. Kapag $lock, naka-lock din ang read ng bayad at check-in para hindi makaligtaan ng lumang
     * MySQL snapshot.
     */
    public function scopeWithClosedDayRecords(Builder $query, bool $lock = false): Builder
    {
        $records = fn ($relation) => $relation->when($lock, fn ($query) => $query->sharedLock());

        return $query->occupyingSlot()->orderBy('reservations.id')->with(['schedule', 'service:id,name', 'user',
            'payment' => $records, 'arrival' => $records]);
    }

    public function scopeOccupyingSlot(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses()));
    }

    public function scopeRecentlyUpdated(Builder $query): Builder
    {
        return $query->orderByDesc('updated_at')->orderByDesc('id');
    }

    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->latest()->orderByDesc('id');
    }

    public function scopeOldestFirst(Builder $query): Builder
    {
        return $query->oldest()->orderBy('id');
    }

    public function scopeWithStatus(Builder $query, ?string $status): Builder
    {
        return $query->when($status, fn (Builder $query) => $query->where('status', $status));
    }

    public function scopeForService(Builder $query, int $serviceId): Builder
    {
        return $query->where('service_id', $serviceId);
    }

    public function scopeForSchedule(Builder $query, int $scheduleId): Builder
    {
        return $query->where('schedule_id', $scheduleId);
    }

    public function scopeInSubmissionOrder(Builder $query): Builder
    {
        return $query->orderBy('id');
    }

    /** Hinahanap sa pangalan ng resident na naka-save sa request, hindi pinapansin ang capital letters. */
    public function scopeOrSubmittedNameContains(Builder $query, string $term): Builder
    {
        return $query->orWhereRaw('LOWER('.self::snapshotResidentNameSql('reservations').") LIKE ? ESCAPE '!'", [SearchTerm::pattern(mb_strtolower($term))]);
    }

    /** Admin search: pangalan ng resident (naipasa o kasalukuyan) o pangalan ng service. */
    public function scopeSearchResidentOrService(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
            $query->whereHas('user', fn (Builder $user) => $user->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('service', fn (Builder $service) => $service->where('name', 'like', '%'.$search.'%'))
                ->orSubmittedNameContains($search);
        }));
    }

    /**
     * SQL para sa pangalan ng resident na naka-save nung ipinasa ang request, para sa joins na may $alias. Puwedeng
     * walang snapshot ang lumang rows, kaya chine-check muna kung tama ang JSON.
     */
    public static function snapshotResidentNameSql(string $alias): string
    {
        if (! preg_match('/\A[a-z_]+\z/', $alias)) {
            throw new LogicException('Unsafe table alias.');
        }
        $value = "JSON_EXTRACT(CASE WHEN JSON_VALID($alias.resident_snapshot) THEN $alias.resident_snapshot ELSE '{}' END, '$.resident_name')";

        return DB::getDriverName() === 'sqlite' ? $value : 'JSON_UNQUOTE('.$value.')';
    }

    /**
     * Top-bar search: request number ("#12"), QR ticket number, pangalan ng resident o service. Ang % at _ ay literal
     * (ine-escape ng SearchTerm).
     */
    public function scopeMatchingSearch(Builder $query, string $term): Builder
    {
        return $query->where(function (Builder $query) use ($term) {
            if (($number = SearchTerm::requestNumber($term)) !== null) {
                $query->orWhere('reservations.id', $number);
            }
            $query->orWhereHas('qrTicket', fn (Builder $ticket) => SearchTerm::whereContains($ticket, ['qr_tickets.ticket_code'], $term))
                ->orWhereHas('user', fn (Builder $user) => SearchTerm::whereContains($user, ['users.name'], $term))
                ->orWhereHas('service', fn (Builder $service) => SearchTerm::whereContains($service, ['services.name'], $term))
                ->orSubmittedNameContains($term);
        });
    }

    /** Search ng resident: pangalan ng service, o request number gaya ng "#12". */
    public function scopeSearchServiceOrNumber(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
            $query->whereHas('service', fn (Builder $service) => $service->where('name', 'like', '%'.$search.'%'));
            $id = ltrim($search, '#');
            if (ctype_digit($id) && strlen($id) <= 18) {
                $query->orWhere('reservations.id', $id);
            }
        }));
    }

    /**
     * Filter chips ng My Requests: "active", "completed", "closed" (Rejected o Cancelled), "history" (lahat ng hindi
     * active, para sa lumang links) at "all".
     */
    public function scopeInResidentView(Builder $query, ?string $view): Builder
    {
        $statuses = array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses());

        return match ($view) {
            'active' => $query->whereIn('status', $statuses),
            'completed' => $query->where('status', ReservationStatus::Completed->value),
            'closed' => $query->whereIn('status', [ReservationStatus::Rejected->value, ReservationStatus::Cancelled->value]),
            'history' => $query->whereNotIn('status', $statuses),
            default => $query,
        };
    }

    /** Active muna bago ang mga tapos na; pagsamahin sa ibang order sa loob ng bawat grupo. */
    public function scopeActiveFirst(Builder $query): Builder
    {
        $statuses = array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses());

        return $query->orderByRaw('CASE WHEN status IN ('.implode(', ', array_fill(0, count($statuses), '?')).') THEN 0 ELSE 1 END', $statuses);
    }

    /** Query: appointment ngayong araw, o lumang request na walang snapshot na ang schedule ay ngayon. */
    public function scopeOnAppointmentDate(Builder $query, string $date): Builder
    {
        return $query->where(function (Builder $query) use ($date) {
            $query->whereDate('appointment_date', $date)->orWhere(fn (Builder $legacy) => $legacy
                ->whereNull('appointment_date')->whereHas('schedule', fn (Builder $schedule) => $schedule->whereDate('date', $date)));
        });
    }

    /** Query: follow-up lists ni admin (read-only). Dito naka-link ang attention items. */
    public function scopeFollowup(Builder $query, ?string $filter): Builder
    {
        $now = now('Asia/Manila');

        return match ($filter) {
            'awaiting_review' => $query->awaitingReview(),
            'cancellation' => $query->withPendingCancellation(),
            'missed' => $query->whereHas('attendanceReview'),
            'past_not_reviewed' => $query->pastNotReviewed($now),
            'past_not_ready' => $query->pastNotReady($now),
            'past_appointment' => $query->pastAppointmentWithoutArrival($now),
            'pickup_unfinished' => $query->pickupNotFinished(),
            'prepare' => $query->toPrepare($now),
            'payment_check' => $query->paymentNeedsChecking(),
            'today' => $query->appointmentsOn($now),
            'rejected_resident' => $query->ofRejectedResidents(),
            'deactivated_resident' => $query->ofDeactivatedResidents(),
            default => $query,
        };
    }

    /** Query: active na requests ng resident na na-reject ang residency pagkatapos magpasa. */
    public function scopeOfRejectedResidents(Builder $query): Builder
    {
        return $query->occupyingSlot()->whereHas('user', fn (Builder $user) => $user->where('residency_status', ResidencyStatus::Rejected->value));
    }

    /** Query: active na requests ng resident na hindi na makakapag-sign in. */
    public function scopeOfDeactivatedResidents(Builder $query): Builder
    {
        return $query->occupyingSlot()->whereHas('user', fn (Builder $user) => $user->where('is_active', false));
    }

    /**
     * Query: filters ng request list ni admin maliban sa status: search, follow-up, service at petsa ng appointment.
     */
    public function scopeAdminFilters(Builder $query, array $filters): Builder
    {
        return $query->searchResidentOrService($filters['search'] ?? '')
            ->followup($filters['followup'] ?? null)
            ->when($filters['service'] ?? null, fn (Builder $query, $service) => $query->forService((int) $service))
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->onAppointmentDate($date));
    }

    /** Query: "Today's appointments" sa dashboard ni admin: requests sa petsa na darating pa o nakuha na. */
    public function scopeDayAgenda(Builder $query, CarbonInterface $day): Builder
    {
        return $query->onAppointmentDate($day->toDateString())
            ->whereNotIn('status', [ReservationStatus::Cancelled, ReservationStatus::Rejected])
            ->with(['user', 'service', 'schedule', 'arrival'])
            ->orderBy('appointment_start_time')->orderBy('id');
    }

    /** Query: requests na naipasa mula $from hanggang bago $until. */
    public function scopeSubmittedBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where('created_at', '>=', $from)->where('created_at', '<', $until);
    }

    /** Query: Pending at Under Review na naghihintay ng review ng office. Ang ibinalik ay naghihintay sa resident. */
    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Pending, ReservationStatus::UnderReview])
            ->whereNot(fn (Builder $query) => $query->waitingForCorrection());
    }

    /** Query: naghihintay ang office sa resident: ibinalik ang request at hindi pa naaayos. */
    public function scopeWaitingForCorrection(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::Pending)->whereNotNull('correction_requested_at')->whereNull('corrected_at');
    }

    /** Query: inayos na ng resident ang request; puwede nang i-review ulit. */
    public function scopeCorrectedByResident(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::Pending)->whereNotNull('corrected_at');
    }

    /** Query: bukas na requests lang na may cancellation request; wala nang kailangang desisyunan sa sarado. */
    public function scopeWithPendingCancellation(Builder $query): Builder
    {
        return $query->occupyingSlot()->whereHas('cancellationRequests', fn (Builder $q) => $q->where('status', 'pending'));
    }

    /** Query: naka-check in pero hindi pa Completed: may bayad, print o huling status pa. */
    public function scopePickupNotFinished(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::ReadyForPickup)->whereHas('arrival');
    }

    /**
     * Query: Approved na requests na ang appointment ay ngayon o bukas (Manila time), kailangang ihanda ang document.
     */
    public function scopeToPrepare(Builder $query, CarbonInterface $now): Builder
    {
        return $query->where('status', ReservationStatus::Approved)
            ->where(fn (Builder $query) => $query->onAppointmentDate($now->toDateString())
                ->orWhere(fn (Builder $query) => $query->onAppointmentDate($now->copy()->addDay()->toDateString())));
    }

    /** Query: naka-record na bayad na hindi tugma sa fee snapshot ng request ("Needs checking"). */
    public function scopePaymentNeedsChecking(Builder $query): Builder
    {
        return $query->whereHas('payment', fn (Builder $payment) => $payment->inconsistent());
    }

    /** Query: active na requests na may appointment sa petsang ito. */
    public function scopeAppointmentsOn(Builder $query, CarbonInterface $day): Builder
    {
        return $query->occupyingSlot()->onAppointmentDate($day->toDateString());
    }

    /** Query: Approved o Ready for Pickup na may appointment sa petsang ito (para sa reminder). */
    public function scopeAppointmentReminderDue(Builder $query, CarbonInterface $day): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])->whereNull('pickup_date')
            ->whereNotNull('appointment_start_time')->whereDate('appointment_date', $day->toDateString());
    }

    /** Query: bukas na requests na pinili ng resident ang ibang araw na ito para kumuha. */
    public function scopeOtherPickupDayOn(Builder $query, CarbonInterface $day): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])
            ->whereDoesntHave('arrival')->whereDate('pickup_date', $day->toDateString())
            ->where('pickup_response', PickupResponse::CannotAttend->value);
    }

    /**
     * Query: bukas na requests na may ibang pickup day sa petsang ito o pagkatapos (chine-check kapag isinara ang
     * araw).
     */
    public function scopeOtherPickupDayFrom(Builder $query, CarbonInterface $day): Builder
    {
        return $query->occupyingSlot()->whereDoesntHave('arrival')->whereDate('pickup_date', '>=', $day->toDateString())
            ->where('pickup_response', PickupResponse::CannotAttend->value);
    }

    /** Query: Approved at Ready for Pickup na inaasahan sa petsa, kasama lahat ng kailangan ng print list. */
    public function scopeForPrintDay(Builder $query, CarbonInterface $day): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])
            ->where(fn (Builder $query) => $query->whereDate('pickup_date', $day->toDateString())
                ->orWhere(fn (Builder $query) => $query->whereNull('pickup_date')->onAppointmentDate($day->toDateString())))
            ->with(['user', 'service:id,name', 'schedule', 'arrival', 'payment', 'document', 'documentAnswers', 'requirementSnapshots', 'attachments'])
            ->withExists(['cancellationRequests as asked_to_cancel' => fn (Builder $asked) => $asked->pending()])
            ->orderBy('appointment_start_time')->orderBy('id');
    }

    /** Query: Ready for Pickup, mas maaga ang appointment sa petsang ito, at walang naka-record na pagdating. */
    public function scopeUncollectedBefore(Builder $query, CarbonInterface $day): Builder
    {
        return $query->where('status', ReservationStatus::ReadyForPickup)->whereDoesntHave('arrival')
            ->whereNotNull('appointment_date')->whereDate('appointment_date', '<', $day->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('pickup_date')->orWhereDate('pickup_date', '<', $day->toDateString()));
    }

    /** Dinadagdag ang ready_at (UTC): kailan huling naging Ready for Pickup, o null kung hindi naka-record. */
    public function scopeWithReadyAt(Builder $query): Builder
    {
        return $query->withMax(['statusHistories as ready_at' => fn (Builder $history) => $history->where('to_status', ReservationStatus::ReadyForPickup->value)], 'changed_at');
    }

    /** Query: susunod na Approved o Ready for Pickup na appointment ng resident na hindi pa nagsisimula. */
    public function scopeNextAppointment(Builder $query, CarbonInterface $now): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])->whereNull('pickup_date')
            ->whereNotNull('appointment_date')->whereNotNull('appointment_start_time')
            ->where(fn (Builder $query) => $query->whereDate('appointment_date', '>', $now->toDateString())
                ->orWhere(fn (Builder $query) => $query->whereDate('appointment_date', $now->toDateString())
                    ->where('appointment_start_time', '>', $now->format('H:i:s'))))
            ->orderBy('appointment_date')->orderBy('appointment_start_time')->orderBy('id');
    }

    /** Query: Pending o Under Review na tapos na ang appointment. */
    public function scopePastNotReviewed(Builder $query, CarbonInterface $now): Builder
    {
        return $this->whereAppointmentEnded($query->whereIn('status', [ReservationStatus::Pending, ReservationStatus::UnderReview]), $now);
    }

    /** Query: Under Review o Approved na natapos ang appointment bago na-ready ang document. */
    public function scopePastNotReady(Builder $query, CarbonInterface $now): Builder
    {
        return $this->whereAppointmentEnded($query->whereIn('status', [ReservationStatus::UnderReview, ReservationStatus::Approved]), $now);
    }

    /** Query: Ready for Pickup na tapos na ang appointment pero walang naka-record na pagdating. */
    public function scopePastAppointmentWithoutArrival(Builder $query, CarbonInterface $now): Builder
    {
        $query->where('status', ReservationStatus::ReadyForPickup)
            ->whereDoesntHave('arrival');

        return $this->whereAppointmentEnded($query, $now);
    }

    private function whereAppointmentEnded(Builder $query, CarbonInterface $now): Builder
    {
        return $query->whereNotNull('appointment_date')->whereNotNull('appointment_start_time')->whereNotNull('appointment_end_time')
            // Hindi pa late ang darating sa ibang araw hangga't hindi pa tapos ang araw na iyon.
            ->where(fn (Builder $query) => $query->whereNull('pickup_date')->orWhereDate('pickup_date', '<', $now->toDateString()))
            ->where(function ($q) use ($now) {
                $q->whereDate('appointment_date', '<', $now->toDateString())
                    ->orWhere(fn ($q) => $q->whereDate('appointment_date', $now->toDateString())->where('appointment_end_time', '<', $now->format('H:i:s')));
            });
    }
}
