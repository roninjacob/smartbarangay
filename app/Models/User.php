<?php

namespace App\Models;

use App\Enums\NotificationCategory;
use App\Enums\ResidencyPendingReason;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Services\AccountNotifications;
use App\Services\ResidentIdentity;
use App\Support\SearchTerm;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    public const UNVERIFIED_RETENTION_DAYS = 7;

    /** Residents list "Residency review" filter (scopeReviewQueue) and its labels. */
    public const REVIEW_QUEUES = ['waiting' => 'Waiting for review', 'new' => 'New accounts', 'changed' => 'Changed profiles', 'resubmitted' => 'Resubmitted'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['residency_status' => 'pending', 'residency_revision' => 0, 'pay_first_before_printing' => false, 'email_reminders' => true, 'email_office_messages' => true];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'contact_number',
        'address',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'residency_status' => ResidencyStatus::class,
            'residency_revision' => 'integer',
            'residency_reviewed_at' => 'immutable_datetime',
            'privacy_consented_at' => 'immutable_datetime',
            'email_reminders' => 'boolean',
            'email_office_messages' => 'boolean',
            'pay_first_before_printing' => 'boolean',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** How often the office marked this resident's pickup as missed, reopened requests included. Information only. */
    public function missedPickups(): int
    {
        return ReservationStatusHistory::missed()->whereHas('reservation', fn (Builder $request) => $request->where('user_id', $this->id))->count();
    }

    public function residencyReviews(): HasMany
    {
        return $this->hasMany(ResidencyReview::class);
    }

    public function residencyResubmissions(): HasMany
    {
        return $this->hasMany(ResidencyResubmission::class);
    }

    public function messageThreads(): HasMany
    {
        return $this->hasMany(MessageThread::class);
    }

    /** Conversations that wait for this person: the number on the Messages menu item. */
    public function waitingConversations(): int
    {
        return $this->role === UserRole::Admin ? MessageThread::needsOffice()->count()
            : $this->messageThreads()->unreadBy(UserRole::Resident)->count();
    }

    /** The conversation about one of this resident's requests, or about their residency; null before the first message. */
    public function messageThread(?Reservation $reservation): ?MessageThread
    {
        return $this->messageThreads()->where('thread_key', MessageThread::keyFor($this, $reservation))->first();
    }

    public function canSubmitReservations(): bool
    {
        return $this->role === UserRole::Resident && $this->is_active && $this->hasVerifiedEmail()
            && $this->residency_status === ResidencyStatus::Approved;
    }

    public function profile(): HasOne
    {
        return $this->hasOne(ResidentProfile::class);
    }

    public function hasStructuredName(): bool
    {
        return filled($this->first_name) && filled($this->last_name);
    }

    public function getFullNameAttribute(): string
    {
        return $this->hasStructuredName()
            ? ResidentIdentity::name($this->only(ResidentIdentity::NAME_FIELDS))
            : (string) $this->name;
    }

    public function ownedProfilePicturePath(): ?string
    {
        $path = $this->profile_picture;

        return is_string($path) && preg_match('#^profile-pictures/'.$this->id.'/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$#D', $path)
            ? $path : null;
    }

    public function homeRouteName(): string
    {
        return match ($this->role) {
            UserRole::Resident => 'resident.home',
            UserRole::Admin => 'admin.home',
        };
    }

    public function preferredTheme(): string
    {
        return $this->theme_preference === 'dark' ? 'dark' : 'light';
    }

    /** Up to two initials for avatars ("Liza Mercado" -> "LM"). */
    public function initials(): string
    {
        return mb_strtoupper(collect(preg_split('/\s+/u', trim((string) $this->name)))
            ->filter()->take(2)->map(fn (string $part) => mb_substr($part, 0, 1))->implode(''));
    }

    public function entryRouteName(): string
    {
        return $this->requiresEmailVerification() ? 'verification.notice' : $this->homeRouteName();
    }

    public function requiresEmailVerification(): bool
    {
        return ! $this->hasVerifiedEmail();
    }

    public function scopeAbandonedResidents(Builder $query, CarbonInterface $cutoff): Builder
    {
        return $query->where('role', UserRole::Resident->value)
            ->whereNull('email_verified_at')->where('created_at', '<=', $cutoff);
    }

    public function checkinLogs(): HasMany
    {
        return $this->hasMany(CheckinLog::class, 'verified_by');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ReservationStatusHistory::class, 'changed_by');
    }

    /** The account id for an email address typed on a sign-in or reset form, or null when none matches. */
    public static function idForEmail(mixed $email): ?int
    {
        $email = is_string($email) ? strtolower(trim($email)) : '';
        $id = $email === '' || strlen($email) > 255 ? null : static::query()->where('email', $email)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function scopeResidents(Builder $query): Builder
    {
        return $query->where('role', UserRole::Resident->value);
    }

    /** Every admin account by name, including inactive ones whose past actions still appear in the activity log. */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('role', UserRole::Admin->value)->orderBy('name')->orderBy('id');
    }

    /** Active, verified admins: the recipients of admin notifications. */
    public function scopeNotifiableAdmins(Builder $query): Builder
    {
        return $query->where('role', UserRole::Admin->value)->where('is_active', true)->whereNotNull('email_verified_at');
    }

    /** Top-bar search: name, email or contact number, with typed % and _ matching themselves. */
    public function scopeMatchingSearch(Builder $query, string $term): Builder
    {
        SearchTerm::whereContains($query, ['users.name', 'users.email', 'users.contact_number'], $term);

        return $query;
    }

    /** Name, email or contact number. */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
            $query->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('contact_number', 'like', '%'.$search.'%');
        }));
    }

    public function scopeAccountStatus(Builder $query, ?string $status): Builder
    {
        return $query->when($status, fn (Builder $query) => $query->where('is_active', $status === 'active'));
    }

    public function scopeVerification(Builder $query, ?string $verification): Builder
    {
        return $query->when($verification, fn (Builder $query) => $verification === 'verified'
            ? $query->whereNotNull('email_verified_at') : $query->whereNull('email_verified_at'));
    }

    public function scopeResidency(Builder $query, ?string $status): Builder
    {
        return $query->when($status, fn (Builder $query) => $query->where('residency_status', $status));
    }

    /**
     * Active, email-verified residents whose residency is Pending. "resubmitted" keeps those who answered a
     * correction request or a rejection; of the others, "changed" keeps those approved before (their profile
     * change moved them back to review) and "new" those never approved.
     */
    public function scopeAwaitingResidencyReview(Builder $query, ?string $kind = null): Builder
    {
        $approved = fn (Builder $review) => $review->where('to_status', ResidencyStatus::Approved->value);

        return $query->residents()->where('residency_status', ResidencyStatus::Pending->value)
            ->where('is_active', true)->whereNotNull('email_verified_at')
            ->when($kind === 'resubmitted', fn (Builder $query) => $query->whereHas('residencyResubmissions', fn (Builder $sent) => $sent->unanswered()))
            ->when(in_array($kind, ['new', 'changed'], true), fn (Builder $query) => $query->whereDoesntHave('residencyResubmissions', fn (Builder $sent) => $sent->unanswered()))
            ->when($kind === 'changed', fn (Builder $query) => $query->whereHas('residencyReviews', $approved))
            ->when($kind === 'new', fn (Builder $query) => $query->whereDoesntHave('residencyReviews', $approved));
    }

    /** Adds what pendingReason() needs, so a list runs no query per row. Call it after select(). */
    public function scopeWithPendingReason(Builder $query): Builder
    {
        return $query->addSelect(['open_resubmission_kind' => ResidencyResubmission::select('kind')->unanswered()
            ->whereColumn('residency_resubmissions.user_id', 'users.id')->orderByDesc('residency_resubmissions.id')->limit(1)])
            ->withExists(['residencyReviews as was_approved' => fn (Builder $review) => $review->where('to_status', ResidencyStatus::Approved->value)]);
    }

    /** Why this resident waits for a decision; null when the residency is not Pending. */
    public function pendingReason(): ?ResidencyPendingReason
    {
        if ($this->residency_status !== ResidencyStatus::Pending) {
            return null;
        }
        $row = array_key_exists('was_approved', $this->attributes) ? $this
            : self::query()->select('id')->withPendingReason()->findOrFail($this->id);

        return ResidencyPendingReason::tryFrom((string) $row->open_resubmission_kind)
            ?? ($row->was_approved ? ResidencyPendingReason::Changed : ResidencyPendingReason::NewAccount);
    }

    /** Resident totals for the Residents page, in one query; "awaiting_review" follows scopeAwaitingResidencyReview(). */
    public static function residentOverview(): self
    {
        return self::query()->residents()->selectRaw(
            'COUNT(*) AS total,
             COALESCE(SUM(CASE WHEN residency_status = ? AND is_active = ? AND email_verified_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS awaiting_review,
             COALESCE(SUM(CASE WHEN residency_status = ? THEN 1 ELSE 0 END), 0) AS approved,
             COALESCE(SUM(CASE WHEN email_verified_at IS NULL THEN 1 ELSE 0 END), 0) AS unverified',
            [ResidencyStatus::Pending->value, true, ResidencyStatus::Approved->value]
        )->firstOrFail();
    }

    /** Residents list filter: "waiting" (all), "new", "changed" or "resubmitted"; null leaves the list unfiltered. */
    public function scopeReviewQueue(Builder $query, ?string $filter): Builder
    {
        return $query->when($filter, fn (Builder $query) => $query->awaitingResidencyReview($filter === 'waiting' ? null : $filter));
    }

    /** A sitio id, or "none" for residents without a chosen sitio. */
    public function scopeInSitio(Builder $query, ?string $sitio): Builder
    {
        return $query->when($sitio, fn (Builder $query) => $sitio === 'none'
            ? $query->whereDoesntHave('profile', fn (Builder $profile) => $profile->whereNotNull('sitio_id'))
            : $query->whereHas('profile', fn (Builder $profile) => $profile->where('sitio_id', (int) $sitio)));
    }

    /** Adds sitio_name in the same query, so a list needs no relationship query per row. */
    public function scopeWithSitioName(Builder $query): Builder
    {
        return $query->addSelect(['sitio_name' => Sitio::select('sitios.name')->join('resident_profiles', 'resident_profiles.sitio_id', '=', 'sitios.id')
            ->whereColumn('resident_profiles.user_id', 'users.id')->limit(1)]);
    }

    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->latest()->orderByDesc('id');
    }

    /** True when the office has active sitios and this resident has not chosen one yet. */
    public function needsSitio(): bool
    {
        return $this->role === UserRole::Resident && Sitio::active()
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('resident_profiles')
                ->where('resident_profiles.user_id', $this->id)->whereNotNull('resident_profiles.sitio_id'))
            ->exists();
    }

    /** Latest residency review, or null before any review. */
    public function latestResidencyReview(): ?ResidencyReview
    {
        return $this->residency_revision > 0 ? $this->residencyReviews()->latest('id')->first() : null;
    }

    public function residencyReviewHistory(): HasMany
    {
        return $this->residencyReviews()->latest('id');
    }

    /** Important notifications this resident has not acknowledged yet, newest first (pop-up and Home banners). */
    public function unacknowledgedNotices(): MorphMany
    {
        return $this->notifications()->where('important', true)->whereNull('acknowledged_at')
            ->reorder()->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Unacknowledged important notices about one request, also when one notice covers several requests. */
    public function noticesAbout(int $reservationId): MorphMany
    {
        return $this->unacknowledgedNotices()->where(fn ($query) => $query->where('data->reservation_id', $reservationId)
            ->orWhereJsonContains('data->reservation_ids', $reservationId));
    }

    /** This admin's contact-number and profile-photo notices about one resident, newest first. */
    public function residentChangeNotices(User $resident): MorphMany
    {
        return $this->notifications()->whereIn('type', [AccountNotifications::ADMIN_CONTACT_UPDATED, AccountNotifications::ADMIN_PHOTO_UPDATED])
            ->where('data->resident_user_id', $resident->id)
            ->reorder()->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Newest first; optionally unread only and/or one category. */
    public function notificationHistory(bool $unreadOnly = false, ?NotificationCategory $category = null): MorphMany
    {
        return $this->notifications()->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->when($category, fn ($query) => $query->whereIn('type', $category->types()))
            ->reorder()->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Notification counts for the filter chips in one grouped query: per category, the total and the unread
     * count, plus the overall totals. Types outside every category count only in the totals.
     *
     * @return array{all: int, unread: int, categories: array<string, array{all: int, unread: int}>}
     */
    public function notificationCounts(): array
    {
        $rows = $this->notifications()->reorder()->select('type')->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN read_at IS NULL THEN 1 ELSE 0 END) AS unread')->groupBy('type')->get();
        $counts = ['all' => 0, 'unread' => 0, 'categories' => array_fill_keys(array_map(fn ($c) => $c->value, NotificationCategory::cases()), ['all' => 0, 'unread' => 0])];
        foreach ($rows as $row) {
            $counts['all'] += (int) $row->total;
            $counts['unread'] += (int) $row->unread;
            if ($category = NotificationCategory::forType($row->type)) {
                $counts['categories'][$category->value]['all'] += (int) $row->total;
                $counts['categories'][$category->value]['unread'] += (int) $row->unread;
            }
        }

        return $counts;
    }
}
