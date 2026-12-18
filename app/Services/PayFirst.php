<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\ActivityEvents;
use Illuminate\Support\Facades\DB;

/**
 * "Pay first before printing": choice ng office para sa isang resident. Hindi nito hinaharangan ang request, ang
 * maagang print lang.
 */
class PayFirst
{
    public function __construct(private readonly ActivityRecorder $activity) {}

    /** Ino-on o ino-off ang pay first ng resident at nire-record sa activity log. */
    public function change(User $admin, int $residentId, bool $on, string $note): void
    {
        DB::transaction(function () use ($admin, $residentId, $on, $note): void {
            app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $resident = User::residents()->lockForUpdate()->findOrFail($residentId);
            $old = self::values($resident);
            $resident->forceFill(['pay_first_before_printing' => $on, 'pay_first_note' => $note === '' ? null : $note]);
            if (! $resident->isDirty()) {
                return;
            }
            $resident->save();
            $this->activity->record(ActivityEvents::PAY_FIRST_CHANGED, $admin->id, $resident->id, $old, self::values($resident));
        });
    }

    private static function values(User $resident): array
    {
        return ['pay_first' => $resident->pay_first_before_printing, 'note' => $resident->pay_first_note];
    }
}
