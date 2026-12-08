<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\UpdateProfilePictureRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UpdateResidentDemographicsRequest;
use App\Models\Sitio;
use App\Models\User;
use App\Rules\ResidentIdentityRules;
use App\Services\AccountNotifications;
use App\Services\ResidencyProfileChanges;
use App\Services\ResidentIdentity;
use App\View\Presenters\ProfilePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $role = $this->profileRole($request);
        $user = $request->user();
        $residentProfile = $role === UserRole::Resident ? $user->profile()->first() : null;
        $sitioMode = $role === UserRole::Resident && ResidentIdentityRules::sitioMode();
        $sitioName = $residentProfile?->sitioLabel();

        return view('profile.edit', [
            'residentProfile' => $residentProfile,
            'profile' => new ProfilePresenter($user, $residentProfile, $sitioMode,
                $sitioMode ? Sitio::selectableFor($residentProfile?->sitio_id)->get(['id', 'name', 'is_active']) : collect(), $sitioName,
                $residentProfile?->sitio_id && ResidentIdentity::streetDuplicatesSitio($residentProfile->address_street, $sitioName)),
            'resumeReservation' => $role === UserRole::Resident && $request->user()->canSubmitReservations() && $request->session()->get('reservation_wizard.resident_id') === $request->user()->id
                && $request->session()->has('reservation_wizard.service_id'),
            'user' => $request->user(), 'roleLabel' => $role === UserRole::Admin ? 'Admin' : 'Resident',
            'navigation' => config('navigation.'.$role->value), 'profileRoutePrefix' => $role->value.'.profile',
            'dashboardDate' => now('Asia/Manila'), 'pageTitle' => 'Profile / Account Settings',
            'pageHeading' => 'Profile / Account Settings', 'pageSection' => 'Account',
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $user = $this->lockedUser($request);
            if ($user->role === UserRole::Resident && $request->formalIdentity()) {
                $profile = $user->profile()->lockForUpdate()->first() ?? $user->profile()->make();
                app(ResidentIdentity::class)->fill($user, $profile, $request->validated());
                $reset = app(ResidencyProfileChanges::class)->record($user, $profile);
                $contactChanged = $user->isDirty('contact_number');
                $profile->save();
                $user->save();
                if ($reset) {
                    app(AccountNotifications::class)->profileReset($user);
                }
                if ($contactChanged) {
                    app(AccountNotifications::class)->contactUpdated($user);
                }

                return;
            }
            if ($user->role === UserRole::Resident && $user->hasStructuredName()) {
                throw ValidationException::withMessages(['first_name' => 'Reload your profile and update the structured personal information.']);
            }
            $user->fill($request->safe()->only(['name', 'contact_number', 'address']));
            $reset = app(ResidencyProfileChanges::class)->record($user, $user);
            $contactChanged = $user->role === UserRole::Resident && $user->isDirty('contact_number');
            $user->save();
            if ($reset) {
                app(AccountNotifications::class)->profileReset($user);
            }
            if ($contactChanged) {
                app(AccountNotifications::class)->contactUpdated($user);
            }
        });

        return to_route($this->profileRole($request)->value.'.profile.edit')->with('status', 'Your profile information has been updated.');
    }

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

    public function updateDemographics(UpdateResidentDemographicsRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            // Same parent lock as reservation submission, including the first profile insert.
            $user = $this->lockedUser($request);
            abort_unless($user->role === UserRole::Resident, 403);
            $profile = $user->profile()->lockForUpdate()->first() ?? $user->profile()->make();
            $profile->forceFill($request->validated());
            if ($user->hasStructuredName()) {
                // A chosen sitio makes the street / landmark optional.
                Validator::make($profile->only(['birthdate', 'address_street']), [
                    'birthdate' => ['required'], 'address_street' => [$profile->sitio_id ? 'nullable' : 'required'],
                ])->validate();
                $user->address = ResidentIdentity::address($profile);
            }
            $reset = app(ResidencyProfileChanges::class)->record($user, $profile);
            $profile->save();
            if ($user->isDirty()) {
                $user->save();
            }
            if ($reset) {
                app(AccountNotifications::class)->profileReset($user);
            }
        });

        return to_route('resident.profile.edit')->with('status', 'Your resident demographic profile has been updated. Existing requests remain unchanged.');
    }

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

    public function picture(Request $request): StreamedResponse
    {
        return $this->pictureResponse($request->user());
    }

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
