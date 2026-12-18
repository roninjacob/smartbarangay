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

/** Account ng user (Resident o Admin), kasama ang role, status at residency. */
class User extends Authenticatable implements MustVerifyEmail
{
    public const UNVERIFIED_RETENTION_DAYS = 7;

    /** Filter na "Residency review" ng residents list (scopeReviewQueue) at ang labels nila. */
    public const REVIEW_QUEUES = ['waiting' => 'Waiting for review', 'new' => 'New accounts', 'changed' => 'Changed profiles', 'resubmitted' => 'Resubmitted'];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['residency_status' => 'pending', 'residency_revision' => 0, 'pay_first_before_printing' => false, 'email_reminders' => true, 'email_office_messages' => true];

    /**
     * Mga column na puwedeng i-mass assign.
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
     * Mga column na hindi isinasama kapag ginawang array o JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Casts ng mga column.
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

    /** Ilang beses minarkahan ng office na hindi dumating ang resident, kasama ang reopened. Pang-info lang. */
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

    /** Conversations na naghihintay sa taong ito: ang bilang sa Messages menu. */
    public function waitingConversations(): int
    {
        return $this->role === UserRole::Admin ? MessageThread::needsOffice()->count()
            : $this->messageThreads()->unreadBy(UserRole::Resident)->count();
    }

    /** Ang conversation tungkol sa isang request o sa residency ng resident; null bago ang unang message. */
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

    /** Hanggang dalawang initials para sa avatar ("Liza Mercado" -> "LM"). */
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

    /** Account id ng email na tinype sa sign-in o reset form; null kapag walang tugma. */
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

    /** Query: lahat ng admin ayon sa pangalan, kasama ang inactive dahil nasa activity log pa ang mga ginawa nila. */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('role', UserRole::Admin->value)->orderBy('name')->orderBy('id');
    }

    /** Query: active at verified na admins, ang pinapadalhan ng admin notifications. */
    public function scopeNotifiableAdmins(Builder $query): Builder
    {
        return $query->where('role', UserRole::Admin->value)->where('is_active', true)->whereNotNull('email_verified_at');
    }

    /** Query: top-bar search sa pangalan, email o contact number; literal ang % at _. */
    public function scopeMatchingSearch(Builder $query, string $term): Builder
    {
        SearchTerm::whereContains($query, ['users.name', 'users.email', 'users.contact_number'], $term);

        return $query;
    }

    /** Query: search sa pangalan, email o contact number. */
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
     * Query: active at verified na residents na Pending ang residency. "resubmitted" para sa sumagot sa ipinaayos o sa
     * reject; sa iba, "changed" para sa dating approved na bumalik sa review dahil nagbago ng profile, at "new" para sa
     * hindi pa na-approve kahit kailan.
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

    /** Dinadagdag ang kailangan ng pendingReason() para walang query bawat row. Tawagin pagkatapos ng select(). */
    public function scopeWithPendingReason(Builder $query): Builder
    {
        return $query->addSelect(['open_resubmission_kind' => ResidencyResubmission::select('kind')->unanswered()
            ->whereColumn('residency_resubmissions.user_id', 'users.id')->orderByDesc('residency_resubmissions.id')->limit(1)])
            ->withExists(['residencyReviews as was_approved' => fn (Builder $review) => $review->where('to_status', ResidencyStatus::Approved->value)]);
    }

    /** Kung bakit naghihintay ng decision ang resident; null kapag hindi Pending ang residency. */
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

    /** Query: totals ng residents para sa Residents page, sa iisang query. */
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

    /**
     * Query: filter ng residents list: "waiting" (lahat), "new", "changed" o "resubmitted"; null kapag walang filter.
     */
    public function scopeReviewQueue(Builder $query, ?string $filter): Builder
    {
        return $query->when($filter, fn (Builder $query) => $query->awaitingResidencyReview($filter === 'waiting' ? null : $filter));
    }

    /** Query: sitio id, o "none" para sa walang napiling sitio. */
    public function scopeInSitio(Builder $query, ?string $sitio): Builder
    {
        return $query->when($sitio, fn (Builder $query) => $sitio === 'none'
            ? $query->whereDoesntHave('profile', fn (Builder $profile) => $profile->whereNotNull('sitio_id'))
            : $query->whereHas('profile', fn (Builder $profile) => $profile->where('sitio_id', (int) $sitio)));
    }

    /** Dinadagdag ang sitio_name sa parehong query para walang hiwalay na query bawat row. */
    public function scopeWithSitioName(Builder $query): Builder
    {
        return $query->addSelect(['sitio_name' => Sitio::select('sitios.name')->join('resident_profiles', 'resident_profiles.sitio_id', '=', 'sitios.id')
            ->whereColumn('resident_profiles.user_id', 'users.id')->limit(1)]);
    }

    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->latest()->orderByDesc('id');
    }

    /** True kapag may active na sitios ang office at hindi pa pumipili ang resident. */
    public function needsSitio(): bool
    {
        return $this->role === UserRole::Resident && Sitio::active()
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('resident_profiles')
                ->where('resident_profiles.user_id', $this->id)->whereNotNull('resident_profiles.sitio_id'))
            ->exists();
    }

    /** Pinakahuling residency review, o null kung wala pa. */
    public function latestResidencyReview(): ?ResidencyReview
    {
        return $this->residency_revision > 0 ? $this->residencyReviews()->latest('id')->first() : null;
    }

    public function residencyReviewHistory(): HasMany
    {
        return $this->residencyReviews()->latest('id');
    }

    /** Mahahalagang notifications na hindi pa na-acknowledge ng resident, pinakabago muna (pop-up at Home banners). */
    public function unacknowledgedNotices(): MorphMany
    {
        return $this->notifications()->where('important', true)->whereNull('acknowledged_at')
            ->reorder()->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Hindi pa na-acknowledge na notices tungkol sa isang request, kahit sakop ng isang notice ang ilang request. */
    public function noticesAbout(int $reservationId): MorphMany
    {
        return $this->unacknowledgedNotices()->where(fn ($query) => $query->where('data->reservation_id', $reservationId)
            ->orWhereJsonContains('data->reservation_ids', $reservationId));
    }

    /** Notices ng admin na ito tungkol sa contact number at profile photo ng isang resident, pinakabago muna. */
    public function residentChangeNotices(User $resident): MorphMany
    {
        return $this->notifications()->whereIn('type', [AccountNotifications::ADMIN_CONTACT_UPDATED, AccountNotifications::ADMIN_PHOTO_UPDATED])
            ->where('data->resident_user_id', $resident->id)
            ->reorder()->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Pinakabago muna; puwedeng unread lang at/o isang category. */
    public function notificationHistory(bool $unreadOnly = false, ?NotificationCategory $category = null): MorphMany
    {
        return $this->notifications()->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->when($category, fn ($query) => $query->whereIn('type', $category->types()))
            ->reorder()->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Query: bilang ng notifications para sa filter chips sa iisang grouped query: bawat category, total at unread,
     * pati overall. Ang types na walang category ay sa total lang binibilang.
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
