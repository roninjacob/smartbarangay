<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ShowsMessages;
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
use App\Services\ResidencyResubmissions;
use App\View\Presenters\ResidencyReviewPresenter;
use App\View\Presenters\ResidentDetailPresenter;
use App\View\Presenters\ResidentListPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Residents ni admin: listahan, details, residency review at activate/deactivate. */
class UserController extends Controller
{
    use ShowsMessages;

    /** Listahan ng residents na may filters. */
    public function index(FilterUsersRequest $request): View
    {
        $filters = $request->validated();
        $search = $filters['search'] ?? '';
        $users = User::residents()
            ->select(['id', 'name', 'email', 'contact_number', 'profile_picture', 'is_active', 'email_verified_at', 'created_at', 'residency_status'])->withPendingReason()
            ->search($search)
            ->accountStatus($filters['status'] ?? null)
            ->verification($filters['verification'] ?? null)
            ->residency($filters['residency'] ?? null)
            ->reviewQueue($filters['review'] ?? null)
            ->inSitio($filters['sitio'] ?? null)
            ->withSitioName()
            ->newestFirst()->paginate(10)->appends($filters);

        $sitios = Sitio::ordered()->get(['id', 'name', 'is_active']);

        return view('admin.users.index', [...$this->shellData('Residents'), 'users' => $users, 'filters' => $filters,
            'overview' => User::residentOverview(), 'sitios' => $sitios, 'reviewQueues' => User::REVIEW_QUEUES, 'list' => new ResidentListPresenter($filters, $sitios)]);
    }

    /** Details ng isang resident. */
    public function show(Request $request, User $user, ResidencyProfileChanges $changes, ResidencyResubmissions $resubmissions): View
    {
        abort_unless($user->role === UserRole::Resident, 404);
        $user->load('profile.sitio');
        $openReview = $resubmissions->openReview($user);
        $pendingReason = $user->pendingReason();

        return view('admin.users.show', [...$this->shellData($user->name), 'resident' => $user,
            'profile' => new ResidentDetailPresenter($user),
            'requests' => $user->reservations()->with(['service', 'schedule'])->newestFirst()->limit(10)->get(),
            'requestCount' => $user->reservations()->count(), 'missedPickups' => $user->missedPickups(),
            'changeNotices' => $request->user()->residentChangeNotices($user)->limit(5)->get(),
            'residency' => new ResidencyReviewPresenter($user, $pendingReason, $openReview,
                $openReview ? $changes->sinceReview($user, $openReview) : $changes->sinceLastApproval($user)['fields'],
                $pendingReason?->isResubmission() ? $user->residencyResubmissions()->latest('id')->first() : null,
                $user->latestResidencyReview()?->load('reviewer:id,name'),
                $user->reservations()->occupyingSlot()->with('service:id,name')->oldestFirst()->get()),
            'conversation' => $this->conversation($request->user(), $user, null),
            'residencyReviews' => $user->residencyReviewHistory()->with('reviewer:id,name')->paginate(10)->withQueryString(),
            'residencyChanges' => AuditLog::residencyChangesFor($user)->with('user:id,name')->paginate(10, ['*'], 'profile_changes_page')->withQueryString()]);
    }

    /** Sine-save ang residency decision (approve, reject o ipaayos). */
    public function reviewResidency(ReviewResidencyRequest $request, User $user, ResidencyProfileChanges $changes): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $user, $data, $changes) {
            $admin = app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $resident = User::residents()->lockForUpdate()->findOrFail($user->id);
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
                'resident_message' => $data['resident_message'] ?? null,
                'fields_to_fix' => $decision === ResidencyStatus::NeedsCorrection ? $request->correctionFields() : null,
                'profile_snapshot' => $decision === ResidencyStatus::Approved ? null : $changes->snapshot($resident), 'reviewed_at' => now()])->save();
            $resident->residency_status = $decision;
            $resident->residency_revision++;
            $resident->residency_reviewed_by = $admin->id;
            $resident->residency_reviewed_at = $review->reviewed_at;
            $resident->save();
            app(AccountNotifications::class)->residencyDecision($resident, $review);
        });

        return to_route('admin.users.show', $user)->with('status', 'Residency review recorded.');
    }

    /** Ina-activate o dine-deactivate ang account. */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $user, $data) {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $resident = User::residents()->lockForUpdate()->findOrFail($user->id);
            if ($resident->is_active !== (bool) $data['expected_is_active']) {
                throw ValidationException::withMessages(['is_active' => 'This account status has changed. Review the current status before updating.']);
            }
            // Hindi puwedeng i-mass assign ang authorization fields. Itong action lang ang puwedeng magpalit ng active
            // status.
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($resident);
            $changed = $resident->is_active !== (bool) $data['is_active'];
            $resident->is_active = (bool) $data['is_active'];
            $resident->save();
            $audit->record($request->user(), $resident, 'updated', $old, $audit->values($resident));
            if ($changed) {
                $notifications = app(AccountNotifications::class);
                $resident->is_active ? $notifications->reactivated($resident) : $notifications->deactivated($resident);
            }
        });

        return to_route('admin.users.show', $user)->with('status', $data['is_active'] ? 'Resident account activated.' : 'Resident account deactivated.');
    }

    private function shellData(string $heading): array
    {
        return ['roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'Residents'];
    }
}
