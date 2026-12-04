<?php

namespace App\Services;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ResidentProfile;
use App\Models\Sitio;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

class ResidencyProfileChanges
{
    public const ACTION = 'residency_profile_changed';

    public const LABELS = ['name' => 'Full name', 'address' => 'Recorded address',
        'first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'suffix' => 'Suffix',
        'birthdate' => 'Birthdate', 'house_unit_number' => 'House / Unit', 'address_street' => 'Street', 'address_zone_purok' => 'Zone / Purok', 'sitio_id' => 'Sitio'];

    /**
     * Called with the parent User locked, after filling fields and before saving either model.
     * Returns true when an Approved residency was moved back to Pending.
     */
    public function record(User $user, Model $profile): bool
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Residency changes require the profile transaction.');
        }
        if ($user->role !== UserRole::Resident) {
            return false;
        }
        $models = match (true) {
            $profile instanceof User && $profile->id === $user->id => [$user],
            $profile instanceof ResidentProfile && $profile->user_id === $user->id => [$user, $profile],
            default => throw new LogicException('Residency changes must belong to the locked resident.'),
        };
        $before = [];
        $after = [];
        foreach ($models as $model) {
            foreach (array_keys(self::LABELS) as $field) {
                if (! $model->isDirty($field)) {
                    continue;
                }
                $old = $model->getOriginal($field);
                $new = $model->getAttribute($field);
                $before[$field] = $old instanceof CarbonInterface ? $old->toDateString() : $old;
                $after[$field] = $new instanceof CarbonInterface ? $new->toDateString() : $new;
            }
        }
        if ($before === []) {
            return false;
        }
        // Not material for residency: the derived address of a structured profile (its parts are compared
        // instead) and choosing a sitio for the first time. Both are still written to the audit below.
        $material = array_diff(array_keys($before), array_filter([
            $profile instanceof ResidentProfile ? 'address' : null,
            array_key_exists('sitio_id', $before) && $before['sitio_id'] === null ? 'sitio_id' : null,
        ]));
        foreach (['sitio_id'] as $field) {
            if (array_key_exists($field, $before)) {
                $before[$field] = $before[$field] ? Sitio::whereKey($before[$field])->value('name') : null;
                $after[$field] = $after[$field] ? Sitio::whereKey($after[$field])->value('name') : null;
            }
        }

        $oldStatus = $user->residency_status;
        $oldRevision = $user->residency_revision;
        if ($material === []) {
            $log = new AuditLog;
            $log->forceFill(['user_id' => $user->id, 'action' => self::ACTION, 'target_id' => $user->id,
                'old_values' => ['residency_status' => $oldStatus->value, 'residency_revision' => $oldRevision, 'fields' => $before],
                'new_values' => ['residency_status' => $oldStatus->value, 'residency_revision' => $oldRevision, 'fields' => $after],
                'created_at' => now('UTC')])->save();

            return false;
        }
        if ($oldStatus === ResidencyStatus::Approved) {
            $user->residency_status = ResidencyStatus::Pending;
            $user->residency_reviewed_by = null;
            $user->residency_reviewed_at = null;
        }
        // Material edits also invalidate an Admin's open form while review is pending.
        $user->residency_revision++;
        $log = new AuditLog;
        $log->forceFill(['user_id' => $user->id, 'action' => self::ACTION, 'target_id' => $user->id,
            'old_values' => ['residency_status' => $oldStatus->value, 'residency_revision' => $oldRevision, 'fields' => $before],
            'new_values' => ['residency_status' => $user->residency_status->value,
                'residency_revision' => $user->residency_revision, 'fields' => $after],
            'created_at' => now('UTC')])->save();

        return $oldStatus === ResidencyStatus::Approved;
    }
}
