<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

class Reservation extends Model
{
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

    public function attachments(): HasMany
    {
        return $this->hasMany(ReservationAttachment::class);
    }

    public function documentAnswers(): HasMany
    {
        return $this->hasMany(ReservationDocumentAnswer::class);
    }

    public function document(): HasOne
    {
        return $this->hasOne(ReservationDocument::class);
    }

    public function qrTicket(): HasOne
    {
        return $this->hasOne(QrTicket::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(ReservationPayment::class);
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

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ReservationStatusHistory::class);
    }

    /** The resident's recorded arrival (CheckInReservations). A verified scan alone is not one. */
    public function arrival(): HasOne
    {
        return $this->hasOne(CheckinLog::class)->where('verification_result', CheckinLog::ARRIVAL);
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

    /** "9:00 AM – 10:00 AM" for the appointment (snapshot, or the schedule for legacy requests). */
    public function getAppointmentTimeRangeAttribute(): string
    {
        return Carbon::parse($this->appointment->start_time)->format('g:i A').' – '.Carbon::parse($this->appointment->end_time)->format('g:i A');
    }

    /** Latest history row that moved the request into the given status. */
    public function latestHistoryTo(ReservationStatus $status, array $columns = ['*']): ?ReservationStatusHistory
    {
        return $this->statusHistories()->where('to_status', $status)->orderByDesc('changed_at')->orderByDesc('id')->first($columns);
    }

    /** Status history for the resident: notes stay admin-only except the resident's own cancellation reason. */
    public function residentVisibleHistories(User $resident): HasMany
    {
        return $this->statusHistories()->select(['id', 'reservation_id', 'from_status', 'to_status', 'changed_at', 'resident_message'])
            ->selectRaw('CASE WHEN to_status = ? AND changed_by = ? THEN notes ELSE NULL END AS cancellation_reason', [ReservationStatus::Cancelled->value, $resident->id])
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
            'COALESCE(SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END), 0) AS needs_review,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS ready_for_pickup,
             COALESCE(SUM(CASE WHEN status = ? AND EXISTS (
                SELECT 1 FROM reservation_status_histories h WHERE h.reservation_id = reservations.id
                AND h.to_status = ? AND h.changed_at >= ? AND h.changed_at < ?
             ) THEN 1 ELSE 0 END), 0) AS completed_today',
            [ReservationStatus::Pending->value, ReservationStatus::UnderReview->value,
                ReservationStatus::ReadyForPickup->value, ReservationStatus::Completed->value,
                ReservationStatus::Completed->value, $completedFrom, $completedUntil]
        )->first();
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

    /** Admin search: resident name or service name. */
    public function scopeSearchResidentOrService(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
            $query->whereHas('user', fn (Builder $user) => $user->where('name', 'like', '%'.$search.'%'))
                ->orWhereHas('service', fn (Builder $service) => $service->where('name', 'like', '%'.$search.'%'));
        }));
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

    /** Resident list tabs: "active" are occupying requests, "history" the rest, "all" no filter. */
    public function scopeInResidentView(Builder $query, ?string $view): Builder
    {
        $statuses = array_map(fn ($status) => $status->value, ReservationStatus::occupyingStatuses());

        return match ($view) {
            'active' => $query->whereIn('status', $statuses),
            'history' => $query->whereNotIn('status', $statuses),
            default => $query,
        };
    }

    /** Appointment today, or a legacy request without a snapshot whose schedule is today. */
    public function scopeOnAppointmentDate(Builder $query, string $date): Builder
    {
        return $query->where(function (Builder $query) use ($date) {
            $query->whereDate('appointment_date', $date)->orWhere(fn (Builder $legacy) => $legacy
                ->whereNull('appointment_date')->whereHas('schedule', fn (Builder $schedule) => $schedule->whereDate('date', $date)));
        });
    }

    /** Admin follow-up lists (read-only). */
    public function scopeFollowup(Builder $query, ?string $filter): Builder
    {
        return match ($filter) {
            'cancellation' => $query->whereHas('cancellationRequests', fn (Builder $q) => $q->where('status', 'pending')),
            'missed' => $query->whereHas('attendanceReview'),
            'past_not_reviewed' => $query->pastNotReviewed(now('Asia/Manila')),
            'past_appointment' => $query->pastAppointmentWithoutArrival(now('Asia/Manila')),
            default => $query,
        };
    }

    /** Pending / Under Review requests whose preserved appointment has ended. */
    public function scopePastNotReviewed(Builder $query, CarbonInterface $now): Builder
    {
        return $this->whereAppointmentEnded($query->whereIn('status', [ReservationStatus::Pending, ReservationStatus::UnderReview]), $now);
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
            ->where(function ($q) use ($now) {
                $q->whereDate('appointment_date', '<', $now->toDateString())
                    ->orWhere(fn ($q) => $q->whereDate('appointment_date', $now->toDateString())->where('appointment_end_time', '<', $now->format('H:i:s')));
            });
    }
}
