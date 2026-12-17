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

class Reservation extends Model
{
    /** Admin list follow-up filters (scopeFollowup) and their labels. */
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

    /** A booking made less than this many hours before its session counts as confirmed without asking. */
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

    /** The files in use. A replaced one is kept on record (replacedAttachments). */
    public function attachments(): HasMany
    {
        return $this->hasMany(ReservationAttachment::class)->whereNull('replaced_at');
    }

    /** Every file ever sent with the request, for the private download. */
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

    /** The certificate in use. A voided one is kept on record (voidedDocuments) and a new one may be printed. */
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

    /** The payment that counts. A void one is kept on record (voidedPayments) and the correct one may be recorded. */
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

    /** The resident's recorded arrival (CheckInReservations). A verified scan alone is not one. */
    public function arrival(): HasOne
    {
        return $this->hasOne(CheckinLog::class)->where('verification_result', CheckinLog::ARRIVAL);
    }

    /** The resident's name as submitted with the request; legacy requests without a snapshot use the account name. */
    public function getSubmittedNameAttribute(): string
    {
        $name = $this->resident_snapshot['resident_name'] ?? null;

        return is_string($name) && trim($name) !== '' ? $name : ($this->user?->name ?? 'Former account');
    }

    /** The account's present name, only when it differs from the submitted one (shown to admins as "Now: ..."). */
    public function getRenamedToAttribute(): ?string
    {
        $current = $this->user?->name;

        return $current !== null && $current !== $this->submitted_name ? $current : null;
    }

    /** Appointment start in Philippine time, from the preserved snapshot; null for legacy requests. */
    public function getAppointmentStartsAtAttribute(): ?CarbonImmutable
    {
        return $this->hasAppointmentSnapshot()
            ? CarbonImmutable::parse($this->appointment_date->format('Y-m-d').' '.$this->appointment_start_time, 'Asia/Manila') : null;
    }

    /** Appointment end in Philippine time; legacy mutable schedules cannot prove a missed visit, so null. */
    public function getAppointmentEndsAtAttribute(): ?CarbonImmutable
    {
        return $this->hasAppointmentSnapshot()
            ? CarbonImmutable::parse($this->appointment_date->format('Y-m-d').' '.$this->appointment_end_time, 'Asia/Manila') : null;
    }

    /** The resident will pick the document up on another day. It is a note for the office; the booked session stays the same. */
    public function hasOtherPickupDay(): bool
    {
        return $this->pickup_date !== null;
    }

    /** The day the resident is expected: the other day they chose, otherwise the appointment. */
    public function getExpectedDateAttribute(): CarbonImmutable
    {
        return CarbonImmutable::parse(($this->pickup_date ?? $this->appointment->date)->toDateString(), 'Asia/Manila');
    }

    /** The end of the expected visit: the appointment, or the whole other day. Null for a legacy request without a snapshot. */
    public function getVisitEndsAtAttribute(): ?CarbonImmutable
    {
        return $this->hasOtherPickupDay() ? $this->expected_date->endOfDay() : $this->appointment_ends_at;
    }

    /** Booked less than 24 hours before the session: the resident just chose it, so they are not asked again. */
    public function isRecentBooking(): bool
    {
        $appointment = $this->appointment;
        $start = CarbonImmutable::parse($appointment->date->toDateString().' '.$appointment->start_time, 'Asia/Manila');

        return $this->created_at !== null && $this->created_at->greaterThan($start->subHours(self::RECENT_BOOKING_HOURS));
    }

    /** The resident will come on expected_date: they said so, chose that day themselves, or booked it a moment ago. */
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
     * The appointment time residents see (snapshot, or the schedule for legacy requests):
     * "Morning, 8:00 AM – 12:00 PM" for an office-hours session, otherwise "9:00 AM – 10:00 AM".
     */
    public function getAppointmentTimeRangeAttribute(): string
    {
        return $this->appointment->timeLabel();
    }

    /** "Morning" or "Afternoon" when the appointment is an office-hours session, otherwise null. */
    public function getAppointmentSessionAttribute(): ?string
    {
        return $this->appointment->sessionName();
    }

    /** Latest history row that moved the request into the given status. */
    public function latestHistoryTo(ReservationStatus $status, array $columns = ['*']): ?ReservationStatusHistory
    {
        return $this->statusHistories()->where('to_status', $status)->orderByDesc('changed_at')->orderByDesc('id')->first($columns);
    }

    /** True when the document was recorded Ready for Pickup before the expected visit ended; only then can it be "missed". */
    public function wasReadyByAppointmentEnd(): bool
    {
        $end = $this->visit_ends_at;
        $readyAt = $this->firstReadyAt();

        return $end !== null && $readyAt !== null && $readyAt->lessThanOrEqualTo($end);
    }

    /** True when history shows the document became Ready for Pickup only after the expected visit ended. */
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

    /** The history row of "Close without release", or null when this request was not closed that way. */
    public function releaseClosure(): ?ReservationStatusHistory
    {
        return $this->status === ReservationStatus::Cancelled
            ? $this->statusHistories()->releaseClosures()->orderByDesc('id')->first() : null;
    }

    /** Another open request of the same resident for the same document. Only one may be open, so it stops a reopening. */
    public function otherOpenRequestForSameService(): ?self
    {
        return self::query()->where('user_id', $this->user_id)->where('service_id', $this->service_id)->whereKeyNot($this->id)->occupyingSlot()->first();
    }

    /** How the office ended this request, or null when the resident cancelled it (also by an approved cancellation request). */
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

    /** The office returned the request and waits for the resident to correct it. It stays Pending and keeps its slot. */
    public function needsCorrection(): bool
    {
        return $this->status === ReservationStatus::Pending && $this->correction_requested_at !== null && $this->corrected_at === null;
    }

    /** What the office asked the resident to correct, while the request waits for it. */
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

    /** Adds closed_without_release (bool) to each row for lists and reports. */
    public function scopeWithReleaseClosure(Builder $query): Builder
    {
        return $query->withExists(['statusHistories as closed_without_release' => fn (Builder $history) => $history->releaseClosures()]);
    }

    /**
     * Status history for the resident: notes stay admin-only except the resident's own cancellation reason.
     * office_cancelled flags a "Cancel by office" or "Close without release" row without exposing its notes.
     */
    public function residentVisibleHistories(User $resident): HasMany
    {
        return $this->statusHistories()->select(['id', 'reservation_id', 'from_status', 'to_status', 'changed_at', 'resident_message'])
            ->selectRaw('CASE WHEN to_status = ? AND changed_by = ? THEN notes ELSE NULL END AS cancellation_reason', [ReservationStatus::Cancelled->value, $resident->id])
            ->selectRaw('CASE WHEN to_status = ? AND notes IN (?, ?) THEN 1 ELSE 0 END AS office_cancelled', [ReservationStatus::Cancelled->value, ReservationFollowups::OFFICE_CANCELLED, ReservationFollowups::CLOSED_WITHOUT_RELEASE])
            ->orderBy('changed_at')->orderBy('id');
    }

    /** Count per status for the given reservation query, with every status present. */
    public static function countsByStatus(Builder $reservations): array
    {
        $totals = (clone $reservations)->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return collect(ReservationStatus::cases())->mapWithKeys(fn ($status) => [$status->value => (int) ($totals[$status->value] ?? 0)])->all();
    }

    /** Admin list overview, independent of list filters; completion time comes from history. */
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

    /** Requests whose appointment slot is on a date in the range; an open end means every later date. */
    public function scopeOnScheduleDates(Builder $query, CarbonInterface $from, ?CarbonInterface $to = null): Builder
    {
        return $query->whereHas('schedule', fn (Builder $schedule) => $schedule->betweenDates($from->toDateString(), $to?->toDateString()));
    }

    /**
     * Active (slot-occupying) requests on today's or a later date whose slot is inactive or whose date is closed. A
     * resident who comes on another day is not affected.
     *
     * @param  list<string>  $closedDates  Y-m-d
     */
    public function scopeNeedingScheduleAction(Builder $query, CarbonInterface $today, array $closedDates): Builder
    {
        return $query->occupyingSlot()->whereNull('pickup_date')->whereHas('schedule', fn (Builder $schedule) => $schedule->betweenDates($today->toDateString(), null)
            ->where(fn (Builder $schedule) => $schedule->where('is_active', false)->orWhere(fn (Builder $closed) => $closed->onDates($closedDates))));
    }

    /**
     * Active requests with everything that decides whether a closed day may cancel them, in a fixed (lock) order. With
     * $lock the payment and arrival are read with a lock too, so an older MySQL snapshot cannot miss one.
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

    /** Matches the resident name saved with the request, ignoring case on every database. */
    public function scopeOrSubmittedNameContains(Builder $query, string $term): Builder
    {
        return $query->orWhereRaw('LOWER('.self::snapshotResidentNameSql('reservations').") LIKE ? ESCAPE '!'", [SearchTerm::pattern(mb_strtolower($term))]);
    }

    /** Admin search: resident name (as submitted or current) or service name. */
    public function scopeSearchResidentOrService(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
            $query->whereHas('user', fn (Builder $user) => $user->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('service', fn (Builder $service) => $service->where('name', 'like', '%'.$search.'%'))
                ->orSubmittedNameContains($search);
        }));
    }

    /**
     * SQL for the resident name saved when the request was submitted, for read models that join reservations as
     * $alias. Legacy rows may have no snapshot, so malformed JSON is guarded before the name is extracted.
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
     * Top-bar search: request number ("#12"), QR ticket number, resident name (as submitted or current) or service name. Typed % and _
     * match themselves (SearchTerm escapes them).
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

    /** Resident search: service name, or a request number such as "#12". */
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
     * My Requests filter chips: "active" are occupying requests, "completed", "closed" (Rejected or Cancelled),
     * "history" (everything not active, kept for older links) and "all" (no filter).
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

    /** Active (occupying) requests before past ones; combine with another order inside each group. */
    public function scopeActiveFirst(Builder $query): Builder
    {
        $statuses = array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses());

        return $query->orderByRaw('CASE WHEN status IN ('.implode(', ', array_fill(0, count($statuses), '?')).') THEN 0 ELSE 1 END', $statuses);
    }

    /** Appointment today, or a legacy request without a snapshot whose schedule is today. */
    public function scopeOnAppointmentDate(Builder $query, string $date): Builder
    {
        return $query->where(function (Builder $query) use ($date) {
            $query->whereDate('appointment_date', $date)->orWhere(fn (Builder $legacy) => $legacy
                ->whereNull('appointment_date')->whereHas('schedule', fn (Builder $schedule) => $schedule->whereDate('date', $date)));
        });
    }

    /** Admin follow-up lists (read-only). The attention items link to these. */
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

    /** Active requests whose resident's residency was rejected after they were submitted. */
    public function scopeOfRejectedResidents(Builder $query): Builder
    {
        return $query->occupyingSlot()->whereHas('user', fn (Builder $user) => $user->where('residency_status', ResidencyStatus::Rejected->value));
    }

    /** Active requests whose resident can no longer sign in. */
    public function scopeOfDeactivatedResidents(Builder $query): Builder
    {
        return $query->occupyingSlot()->whereHas('user', fn (Builder $user) => $user->where('is_active', false));
    }

    /** Admin request list filters other than status: search, follow-up list, service and appointment date. */
    public function scopeAdminFilters(Builder $query, array $filters): Builder
    {
        return $query->searchResidentOrService($filters['search'] ?? '')
            ->followup($filters['followup'] ?? null)
            ->when($filters['service'] ?? null, fn (Builder $query, $service) => $query->forService((int) $service))
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->onAppointmentDate($date));
    }

    /** Admin dashboard "Today's appointments": requests on the date that are still coming or already collected. */
    public function scopeDayAgenda(Builder $query, CarbonInterface $day): Builder
    {
        return $query->onAppointmentDate($day->toDateString())
            ->whereNotIn('status', [ReservationStatus::Cancelled, ReservationStatus::Rejected])
            ->with(['user', 'service', 'schedule', 'arrival'])
            ->orderBy('appointment_start_time')->orderBy('id');
    }

    /** Requests submitted from $from up to (not including) $until. */
    public function scopeSubmittedBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where('created_at', '>=', $from)->where('created_at', '<', $until);
    }

    /** Pending and Under Review: requests waiting for the office's review. A returned one waits for its resident instead. */
    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Pending, ReservationStatus::UnderReview])
            ->whereNot(fn (Builder $query) => $query->waitingForCorrection());
    }

    /** The office waits for the resident: the request was returned and not corrected yet. */
    public function scopeWaitingForCorrection(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::Pending)->whereNotNull('correction_requested_at')->whereNull('corrected_at');
    }

    /** The resident corrected the request; the office can review it again. */
    public function scopeCorrectedByResident(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::Pending)->whereNotNull('corrected_at');
    }

    /** Only open requests: a closed one has nothing left to decide, even if an older record still says pending. */
    public function scopeWithPendingCancellation(Builder $query): Builder
    {
        return $query->occupyingSlot()->whereHas('cancellationRequests', fn (Builder $q) => $q->where('status', 'pending'));
    }

    /** Checked in but not Completed yet: payment, printing or the final status change is still open. */
    public function scopePickupNotFinished(Builder $query): Builder
    {
        return $query->where('status', ReservationStatus::ReadyForPickup)->whereHas('arrival');
    }

    /** Approved requests whose appointment is today or tomorrow (Philippine time): the document should be prepared. */
    public function scopeToPrepare(Builder $query, CarbonInterface $now): Builder
    {
        return $query->where('status', ReservationStatus::Approved)
            ->where(fn (Builder $query) => $query->onAppointmentDate($now->toDateString())
                ->orWhere(fn (Builder $query) => $query->onAppointmentDate($now->copy()->addDay()->toDateString())));
    }

    /** A recorded payment that does not match the request's fee snapshot (the "Needs checking" payments). */
    public function scopePaymentNeedsChecking(Builder $query): Builder
    {
        return $query->whereHas('payment', fn (Builder $payment) => $payment->inconsistent());
    }

    /** Active (slot-occupying) requests with an appointment on the given Philippine date. */
    public function scopeAppointmentsOn(Builder $query, CarbonInterface $day): Builder
    {
        return $query->occupyingSlot()->onAppointmentDate($day->toDateString());
    }

    /** Approved or Ready for Pickup requests whose appointment is on the given date (resident reminder). */
    public function scopeAppointmentReminderDue(Builder $query, CarbonInterface $day): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])->whereNull('pickup_date')
            ->whereNotNull('appointment_start_time')->whereDate('appointment_date', $day->toDateString());
    }

    /** Open requests whose resident chose the given other day to pick the document up. */
    public function scopeOtherPickupDayOn(Builder $query, CarbonInterface $day): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])
            ->whereDoesntHave('arrival')->whereDate('pickup_date', $day->toDateString())
            ->where('pickup_response', PickupResponse::CannotAttend->value);
    }

    /** Open requests with another pickup day on or after the given date (checked when a day is closed). */
    public function scopeOtherPickupDayFrom(Builder $query, CarbonInterface $day): Builder
    {
        return $query->occupyingSlot()->whereDoesntHave('arrival')->whereDate('pickup_date', '>=', $day->toDateString())
            ->where('pickup_response', PickupResponse::CannotAttend->value);
    }

    /** Approved and Ready for Pickup requests expected on the date, with everything the print list needs. */
    public function scopeForPrintDay(Builder $query, CarbonInterface $day): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])
            ->where(fn (Builder $query) => $query->whereDate('pickup_date', $day->toDateString())
                ->orWhere(fn (Builder $query) => $query->whereNull('pickup_date')->onAppointmentDate($day->toDateString())))
            ->with(['user', 'service:id,name', 'schedule', 'arrival', 'payment', 'document', 'documentAnswers', 'requirementSnapshots', 'attachments'])
            ->withExists(['cancellationRequests as asked_to_cancel' => fn (Builder $asked) => $asked->pending()])
            ->orderBy('appointment_start_time')->orderBy('id');
    }

    /** Ready for Pickup, appointment on an earlier day than the given one, and no recorded arrival. */
    public function scopeUncollectedBefore(Builder $query, CarbonInterface $day): Builder
    {
        return $query->where('status', ReservationStatus::ReadyForPickup)->whereDoesntHave('arrival')
            ->whereNotNull('appointment_date')->whereDate('appointment_date', '<', $day->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('pickup_date')->orWhereDate('pickup_date', '<', $day->toDateString()));
    }

    /** Adds ready_at (UTC): when the request last became Ready for Pickup, or null when that was not recorded. */
    public function scopeWithReadyAt(Builder $query): Builder
    {
        return $query->withMax(['statusHistories as ready_at' => fn (Builder $history) => $history->where('to_status', ReservationStatus::ReadyForPickup->value)], 'changed_at');
    }

    /** The resident's next Approved or Ready for Pickup appointment that has not started yet. */
    public function scopeNextAppointment(Builder $query, CarbonInterface $now): Builder
    {
        return $query->whereIn('status', [ReservationStatus::Approved, ReservationStatus::ReadyForPickup])->whereNull('pickup_date')
            ->whereNotNull('appointment_date')->whereNotNull('appointment_start_time')
            ->where(fn (Builder $query) => $query->whereDate('appointment_date', '>', $now->toDateString())
                ->orWhere(fn (Builder $query) => $query->whereDate('appointment_date', $now->toDateString())
                    ->where('appointment_start_time', '>', $now->format('H:i:s'))))
            ->orderBy('appointment_date')->orderBy('appointment_start_time')->orderBy('id');
    }

    /** Pending / Under Review requests whose preserved appointment has ended. */
    public function scopePastNotReviewed(Builder $query, CarbonInterface $now): Builder
    {
        return $this->whereAppointmentEnded($query->whereIn('status', [ReservationStatus::Pending, ReservationStatus::UnderReview]), $now);
    }

    /** Under Review / Approved requests whose preserved appointment has ended before the document was ready. */
    public function scopePastNotReady(Builder $query, CarbonInterface $now): Builder
    {
        return $this->whereAppointmentEnded($query->whereIn('status', [ReservationStatus::UnderReview, ReservationStatus::Approved]), $now);
    }

    /** Ready for Pickup requests whose preserved appointment has ended without a recorded arrival. */
    public function scopePastAppointmentWithoutArrival(Builder $query, CarbonInterface $now): Builder
    {
        $query->where('status', ReservationStatus::ReadyForPickup)
            ->whereDoesntHave('arrival');

        return $this->whereAppointmentEnded($query, $now);
    }

    private function whereAppointmentEnded(Builder $query, CarbonInterface $now): Builder
    {
        return $query->whereNotNull('appointment_date')->whereNotNull('appointment_start_time')->whereNotNull('appointment_end_time')
            // Somebody who comes on another day is not late before that day is over.
            ->where(fn (Builder $query) => $query->whereNull('pickup_date')->orWhereDate('pickup_date', '<', $now->toDateString()))
            ->where(function ($q) use ($now) {
                $q->whereDate('appointment_date', '<', $now->toDateString())
                    ->orWhere(fn ($q) => $q->whereDate('appointment_date', $now->toDateString())->where('appointment_end_time', '<', $now->format('H:i:s')));
            });
    }
}
