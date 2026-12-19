<?php

namespace App\Http\Controllers;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ShowsMessages;
use App\Http\Requests\UpdateProfilePictureRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UpdateResidentDemographicsRequest;
use App\Models\Sitio;
use App\Models\User;
use App\Rules\ResidentIdentityRules;
use App\Services\AccountNotifications;
use App\Services\NotificationStore;
use App\Services\ResidencyProfileChanges;
use App\Services\ResidencyResubmissions;
use App\Services\ResidentIdentity;
use App\View\Presenters\ProfilePresenter;
use App\View\Presenters\ResidencyResubmitPresenter;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Profile page: personal details, address, contact at profile picture. */
class ProfileController extends Controller
{
    use ShowsMessages;

    /** Ipinapakita ang profile page. */
    public function edit(Request $request, ResidencyResubmissions $resubmissions, ResidencyProfileChanges $changes, NotificationStore $notices): View
    {
        $role = $this->profileRole($request);
        $user = $request->user();
        $residentProfile = $role === UserRole::Resident ? $user->profile()->first() : null;
        $sitioMode = $role === UserRole::Resident && ResidentIdentityRules::sitioMode();
        $sitioName = $residentProfile?->sitioLabel();
        $openReview = null;
        if ($role === UserRole::Resident) {
            $openReview = $resubmissions->openReview($user);
            // Nandito na ang decision at message ng office, kaya hindi na lalabas ulit bilang pop-up.
            $notices->acknowledge($user->unacknowledgedNotices()->whereIn('type', AccountNotifications::RESIDENT_TYPES));
        }

        return view('profile.edit', [
            'residentProfile' => $residentProfile,
            'profile' => new ProfilePresenter($user, $residentProfile, $sitioMode,
                $sitioMode ? Sitio::selectableFor($residentProfile?->sitio_id)->get(['id', 'name', 'is_active']) : collect(), $sitioName,
                $residentProfile?->sitio_id && ResidentIdentity::streetDuplicatesSitio($residentProfile->address_street, $sitioName),
                $user->residency_status === ResidencyStatus::NeedsCorrection ? $openReview?->correctionFields() ?? [] : []),
            'resubmit' => $role === UserRole::Resident && in_array($user->residency_status, [ResidencyStatus::NeedsCorrection, ResidencyStatus::Rejected], true)
                ? new ResidencyResubmitPresenter($user->residency_status, array_keys($changes->sinceReview($user, $openReview)), $resubmissions->waitMessage($user)) : null,
            'conversation' => $role === UserRole::Resident ? $this->conversation($user, $user, null) : null,
            'resumeReservation' => $role === UserRole::Resident && $request->user()->canSubmitReservations() && $request->session()->get('reservation_wizard.resident_id') === $request->user()->id
                && $request->session()->has('reservation_wizard.service_id'),
            'user' => $request->user(), 'roleLabel' => $role === UserRole::Admin ? 'Admin' : 'Resident',
            'navigation' => config('navigation.'.$role->value), 'profileRoutePrefix' => $role->value.'.profile',
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'Profile / Account Settings',
            'pageHeading' => 'Profile / Account Settings', 'pageSection' => 'Account',
        ]);
    }

    /** Sine-save ang profile; ang palit sa pangalan o address ay bumabalik sa residency review. */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $user = $this->lockedUser($request);
            $formal = $user->role === UserRole::Resident && $request->formalIdentity();
            $profile = $formal ? ($user->profile()->lockForUpdate()->first() ?? $user->profile()->make()) : null;
            $values = $request->validated();
            if ($request->has('profile_section')) {
                $keys = $request->sectionKeys();
                if ($values['section_revision'] !== ResidentIdentity::sectionRevision($user, $profile, $keys)) {
                    throw ValidationException::withMessages(['profile' => 'This section changed in another tab. Reload your profile before saving.']);
                }
                $values = array_intersect_key($values, array_flip($keys));
            }
            if ($formal) {
                if ($request->has('profile_section') && $request->input('profile_section') !== 'address') {
                    if ($request->input('profile_section') === 'personal') {
                        $profile->birthdate = $values['birthdate'];
                        $user->forceFill(array_replace(array_fill_keys(ResidentIdentity::NAME_FIELDS, null),
                            array_intersect_key($values, array_flip(ResidentIdentity::NAME_FIELDS))));
                        $user->name = ResidentIdentity::name($user->only(ResidentIdentity::NAME_FIELDS));
                    } else {
                        $user->contact_number = $values['contact_number'];
                    }
                } else {
                    app(ResidentIdentity::class)->fill($user, $profile, $values + $user->only([...ResidentIdentity::NAME_FIELDS, 'contact_number']));
                }
                $saved = $this->recordChanges($user, $profile);
                $profile->save();
                $user->save();
                $saved();

                return;
            }
            if ($user->role === UserRole::Resident && $user->hasStructuredName()) {
                throw ValidationException::withMessages(['first_name' => 'Reload your profile and update the structured personal information.']);
            }
            $user->fill($request->safe()->only(['name', 'contact_number', 'address']));
            $saved = $this->recordChanges($user, $user);
            $user->save();
            $saved();
        });

        return to_route($this->profileRole($request)->value.'.profile.edit')->with('status', 'Your profile information has been updated.');
    }

    /** Sine-save ang bagong profile picture sa private storage. */
    public function updatePicture(UpdateProfilePictureRequest $request): RedirectResponse
    {
        $newPath = null;
        try {
            $oldPath = DB::transaction(function () use ($request, &$newPath) {
                $user = $this->lockedUser($request);
                $oldPath = $user->ownedProfilePicturePath();
                $newPath = $request->file('profile_picture')->store('profile-pictures/'.$user->id, 'local');
                if (! $newPath) {
                    throw ValidationException::withMessages(['profile_picture' => 'We could not save your picture. Please try again.']);
                }
                $user->profile_picture = $newPath;
                $user->save();
                if ($user->role === UserRole::Resident) {
                    app(AccountNotifications::class)->photoUpdated($user);
                }

                return $oldPath;
            });
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }
        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return to_route($this->profileRole($request)->value.'.profile.edit')->with('status', 'Your profile picture has been updated.');
    }

    /** Sine-save ang demographic details ng resident. */
    public function updateDemographics(UpdateResidentDemographicsRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            // Parehong lock ng user gaya ng pagpasa ng request, kasama ang unang insert ng profile.
            $user = $this->lockedUser($request);
            abort_unless($user->role === UserRole::Resident, 403);
            $profile = $user->profile()->lockForUpdate()->first() ?? $user->profile()->make();
            $profile->forceFill($request->validated());
            if ($user->hasStructuredName()) {
                // Kapag may napiling sitio, optional na ang street o landmark.
                Validator::make($profile->only(['birthdate', 'address_street']), [
                    'birthdate' => ['required'], 'address_street' => [$profile->sitio_id ? 'nullable' : 'required'],
                ])->validate();
                $user->address = ResidentIdentity::address($profile);
            }
            $saved = $this->recordChanges($user, $profile);
            $profile->save();
            if ($user->isDirty()) {
                $user->save();
            }
            $saved();
        });

        return to_route('resident.profile.edit')->with('status', 'Your resident demographic profile has been updated. Existing requests remain unchanged.');
    }

    /** Tinatanggal ang profile picture. */
    public function destroyPicture(Request $request): RedirectResponse
    {
        $oldPath = DB::transaction(function () use ($request) {
            $user = $this->lockedUser($request);
            $oldPath = $user->ownedProfilePicturePath();
            $user->profile_picture = null;
            $user->save();

            return $oldPath;
        });
        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return to_route($this->profileRole($request)->value.'.profile.edit')->with('status', 'Your profile picture has been removed.');
    }

    /** Ibinibigay ang sariling profile picture. */
    public function picture(Request $request): StreamedResponse
    {
        return $this->pictureResponse($request->user());
    }

    /** Ibinibigay kay admin ang profile picture ng isang resident. */
    public function residentPicture(User $user): StreamedResponse
    {
        abort_unless($user->role === UserRole::Resident, 404);

        return $this->pictureResponse($user);
    }

    private function pictureResponse(User $user): StreamedResponse
    {
        $path = $user->ownedProfilePicturePath();
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Nire-record ang palit sa pangalan at address bago i-save (bumabalik sa review ang approved na residency) at
     * ibinabalik kung ano ang iaanunsyo pagkatapos ma-save.
     */
    private function recordChanges(User $user, Model $profile): Closure
    {
        $reset = app(ResidencyProfileChanges::class)->record($user, $profile);
        $edited = $user->isDirty('residency_revision');
        $contactChanged = $user->role === UserRole::Resident && $user->isDirty('contact_number');

        return function () use ($user, $reset, $edited, $contactChanged): void {
            $notifications = app(AccountNotifications::class);
            if ($reset) {
                $notifications->profileReset($user);
            } elseif ($edited) {
                $notifications->pendingProfileEdited($user);
            }
            if ($contactChanged) {
                $notifications->contactUpdated($user);
            }
        };
    }

    private function lockedUser(Request $request): User
    {
        $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
        abort_unless($user->role === $this->profileRole($request) && $user->is_active && $user->hasVerifiedEmail(), 403);

        return $user;
    }

    private function profileRole(Request $request): UserRole
    {
        return $request->routeIs('admin.profile.*') ? UserRole::Admin : UserRole::Resident;
    }
}
