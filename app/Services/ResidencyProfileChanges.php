<?php

namespace App\Services;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ResidencyReview;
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
     * Why a Pending resident is waiting: never approved ("new"), or changed since the last approval, with each
     * changed field's value at approval and its current value (from the profile change audit).
     *
     * @return array{changed: bool, fields: array<string, array{0: ?string, 1: ?string}>}
     */
    public function sinceLastApproval(User $resident): array
    {
        $approval = $resident->residencyReviews()->where('to_status', ResidencyStatus::Approved->value)->latest('id')->first(['id', 'reviewed_at']);
        if (! $approval) {
            return ['changed' => false, 'fields' => []];
        }

        return ['changed' => true, 'fields' => $this->auditedSince($resident, $approval->reviewed_at)];
    }

    /**
     * What the office judges in a residency review, stored with each correction request and rejection.
     *
     * @return array<string, ?string>
     */
    public function snapshot(User $resident): array
    {
        $profile = $resident->profile()->with('sitio:id,name')->first();
        $values = $resident->only(['name', 'first_name', 'middle_name', 'last_name', 'suffix', 'address', 'contact_number']);

        return [...$values, 'birthdate' => $profile?->birthdate?->toDateString(), 'house_unit_number' => $profile?->house_unit_number,
            'address_street' => $profile?->address_street, 'address_zone_purok' => $profile?->address_zone_purok, 'sitio_id' => $profile?->sitio?->name];
    }

    /**
     * Every profile value that differs from the one the office decided on. Reviews from before snapshots existed
     * use the profile change audit, which does not include the contact number.
     *
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public function sinceReview(User $resident, ?ResidencyReview $review): array
    {
        if ($review === null) {
            return [];
        }
        if ($review->profile_snapshot === null) {
            return $this->auditedSince($resident, $review->reviewed_at);
        }
        $old = $review->profile_snapshot;
        $new = $this->snapshot($resident);
        $changes = [];
        foreach (self::LABELS + ['contact_number' => 'Contact number'] as $field => $label) {
            if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                $changes[$field] = [$label, [$old[$field] ?? null, $new[$field] ?? null]];
            }
        }
        // The full name and the recorded address are built from their parts, which are listed already.
        if (filled($old['first_name'] ?? null) && filled($new['first_name'])) {
            unset($changes['name']);
        }
        if (array_intersect_key($changes, array_flip(['house_unit_number', 'address_street', 'address_zone_purok', 'sitio_id'])) !== []) {
            unset($changes['address']);
        }

        return array_column($changes, 1, 0);
    }

    /** @return array<string, array{0: ?string, 1: ?string}> label => [value then, value now] */
    private function auditedSince(User $resident, CarbonInterface $since): array
    {
        $fields = [];
        foreach (AuditLog::residencyChangesFor($resident)->where('created_at', '>=', $since)->reorder()->orderBy('id')->get() as $log) {
            foreach ($log->new_values['fields'] ?? [] as $field => $new) {
                $old = array_key_exists($field, $fields) ? $fields[$field][0] : ($log->old_values['fields'][$field] ?? null);
                $fields[$field] = [$old, $new];
            }
        }
        $changes = [];
        foreach ($fields as $field => [$old, $new]) {
            if ($old !== $new && isset(self::LABELS[$field])) {
                $changes[self::LABELS[$field]] = [$old === null ? null : (string) $old, $new === null ? null : (string) $new];
            }
        }

        return $changes;
    }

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
            app(ActivityRecorder::class)->record(self::ACTION, $user->id, $user->id,
                ['residency_status' => $oldStatus->value, 'residency_revision' => $oldRevision, 'fields' => $before],
                ['residency_status' => $oldStatus->value, 'residency_revision' => $oldRevision, 'fields' => $after]);

            return false;
        }
        if ($oldStatus === ResidencyStatus::Approved) {
            $user->residency_status = ResidencyStatus::Pending;
            $user->residency_reviewed_by = null;
            $user->residency_reviewed_at = null;
        }
        // Material edits also invalidate an Admin's open form while review is pending.
        $user->residency_revision++;
        app(ActivityRecorder::class)->record(self::ACTION, $user->id, $user->id,
            ['residency_status' => $oldStatus->value, 'residency_revision' => $oldRevision, 'fields' => $before],
            ['residency_status' => $user->residency_status->value, 'residency_revision' => $user->residency_revision, 'fields' => $after]);

        return $oldStatus === ResidencyStatus::Approved;
    }
}
