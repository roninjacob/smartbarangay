<?php

namespace App\Services;

use App\Models\User;
use App\Support\ActivityEvents;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin account rescue from the server console only (smartbarangay:admin-password and smartbarangay:admin-status).
 * The website never manages admin accounts.
 */
class AdminAccountAccess
{
    public function __construct(private readonly ActivityRecorder $activity) {}

    public function resetPassword(User $admin, string $password): void
    {
        DB::transaction(function () use ($admin, $password): void {
            $locked = User::notifiableAdmins()->lockForUpdate()->find($admin->id)
                ?? throw new DomainException('This admin account changed. Run the command again.');
            $locked->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $this->endSessions($locked);
            $this->activity->record(ActivityEvents::ADMIN_PASSWORD_RESET, null, $locked->id, [], ['sessions_ended' => true]);
        });
    }

    public function setActive(User $admin, bool $active): void
    {
        DB::transaction(function () use ($admin, $active): void {
            // Locks every usable admin, so two deactivations at once cannot remove the last one.
            $usable = User::notifiableAdmins()->orderBy('id')->lockForUpdate()->get();
            $locked = User::admins()->lockForUpdate()->findOrFail($admin->id);
            if ($locked->is_active === $active) {
                throw new DomainException('This admin account is already '.($active ? 'active.' : 'deactivated.'));
            }
            if (! $active && $usable->contains($locked) && $usable->count() === 1) {
                throw new DomainException('This is the last active, verified admin. Create or activate another admin first.');
            }
            $locked->forceFill(['is_active' => $active, ...($active ? [] : ['remember_token' => Str::random(60)])])->save();
            if (! $active) {
                $this->endSessions($locked);
            }
            $this->activity->record($active ? ActivityEvents::ADMIN_ACTIVATED : ActivityEvents::ADMIN_DEACTIVATED, null, $locked->id,
                ['is_active' => ! $active], ['is_active' => $active]);
        });
    }

    /**
     * With database sessions (the live setting) every browser is signed out at once. With any other driver the
     * changed password hash or inactive account ends the session on its next request.
     */
    private function endSessions(User $admin): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $admin->id)->delete();
        }
    }
}
