<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterUsersRequest;
use App\Http\Requests\Admin\ReviewResidencyRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\AuditLog;
use App\Models\ResidencyReview;
use App\Models\Sitio;
use App\Models\User;
use App\Services\AccountEligibility;
use App\Services\AccountNotifications;
use App\Services\ConfigurationAudit;
use App\Services\ResidencyProfileChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(FilterUsersRequest $request): View
    {
        $filters = $request->validated();
        $search = $filters['search'] ?? '';
        $users = User::query()->where('role', UserRole::Resident->value)
            ->select(['id', 'name', 'email', 'contact_number', 'profile_picture', 'is_active', 'email_verified_at', 'created_at', 'residency_status'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('contact_number', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('is_active', $status === 'active'))
            ->when($filters['verification'] ?? null, function (Builder $query, string $verification) {
                $verification === 'verified' ? $query->whereNotNull('email_verified_at') : $query->whereNull('email_verified_at');
            })
            ->when($filters['residency'] ?? null, fn (Builder $query, string $status) => $query->where('residency_status', $status))
            ->when($filters['sitio'] ?? null, function (Builder $query, string $sitio) {
                $sitio === 'none'
                    ? $query->whereDoesntHave('profile', fn (Builder $profile) => $profile->whereNotNull('sitio_id'))
                    : $query->whereHas('profile', fn (Builder $profile) => $profile->where('sitio_id', (int) $sitio));
            })
            // Sitio name in the same query (no relationship queries per page).
            ->addSelect(['sitio_name' => Sitio::select('sitios.name')->join('resident_profiles', 'resident_profiles.sitio_id', '=', 'sitios.id')
                ->whereColumn('resident_profiles.user_id', 'users.id')->limit(1)])
            ->latest()->orderByDesc('id')->paginate(10)->appends($filters);

        return view('admin.users.index', [...$this->shellData('User Management'), 'users' => $users, 'filters' => $filters,
            'sitios' => Sitio::ordered()->get(['id', 'name', 'is_active'])]);
    }

    public function show(User $user): View
    {
        abort_unless($user->role === UserRole::Resident, 404);

        return view('admin.users.show', [...$this->shellData('Resident Account Details'), 'resident' => $user,
            'residencyReviews' => $user->residencyReviews()->with('reviewer:id,name')->latest('id')->paginate(10)->withQueryString(),
            'residencyChanges' => AuditLog::where('action', ResidencyProfileChanges::ACTION)->where('target_id', $user->id)
                ->with('user:id,name')->latest('id')->paginate(10, ['*'], 'profile_changes_page')->withQueryString()]);
    }

    public function reviewResidency(ReviewResidencyRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $user, $data) {
            $admin = app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $resident = User::where('role', UserRole::Resident->value)->lockForUpdate()->findOrFail($user->id);
            if ($resident->residency_revision !== (int) $data['expected_residency_revision']) {
                throw ValidationException::withMessages(['residency_status' => 'This residency review has changed. Reload the account before reviewing again.']);
            }
            $decision = ResidencyStatus::from($data['residency_status']);
            if ($resident->residency_status === $decision) {
                throw ValidationException::withMessages(['residency_status' => 'This resident already has the selected residency status.']);
            }
            $review = new ResidencyReview;
            $review->forceFill(['user_id' => $resident->id, 'reviewed_by' => $admin->id,
                'from_status' => $resident->residency_status, 'to_status' => $decision,
                'resident_message' => $data['resident_message'] ?? null, 'reviewed_at' => now()])->save();
            $resident->residency_status = $decision;
            $resident->residency_revision++;
            $resident->residency_reviewed_by = $admin->id;
            $resident->residency_reviewed_at = $review->reviewed_at;
            $resident->save();
            app(AccountNotifications::class)->residencyDecision($resident, $review);
        });

        return to_route('admin.users.show', $user)->with('status', 'Residency review recorded.');
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $user, $data) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $resident = User::where('role', UserRole::Resident->value)->lockForUpdate()->findOrFail($user->id);
            if ($resident->is_active !== (bool) $data['expected_is_active']) {
                throw ValidationException::withMessages(['is_active' => 'This account status has changed. Review the current status before updating.']);
            }
            // Authorization fields stay guarded against mass assignment. Only this approved action may change active status.
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($resident);
            $reactivated = ! $resident->is_active && (bool) $data['is_active'];
            $resident->is_active = (bool) $data['is_active'];
            $resident->save();
            $audit->record($request->user(), $resident, 'updated', $old, $audit->values($resident));
            if ($reactivated) {
                app(AccountNotifications::class)->reactivated($resident);
            }
        });

        return to_route('admin.users.show', $user)->with('status', $data['is_active'] ? 'Resident account activated.' : 'Resident account deactivated.');
    }

    private function shellData(string $heading): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'User Management'];
    }
}
