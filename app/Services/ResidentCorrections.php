<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;
use App\Support\ActivityEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Return for correction" at ang sariling palit ng resident. Bumabalik sa Pending ang request na may message at hawak
 * pa rin ang slot. Habang Pending, puwedeng baguhin ng resident ang sagot at palitan ang files; naka-record pa rin ang
 * napalitan na file.
 */
class ResidentCorrections
{
    /** Status note ng ibinalik na request; hiwalay ang message sa resident. */
    public const RETURNED = 'Returned for correction';

    public function __construct(private readonly SavedDocumentFields $fields, private readonly ReservationFileUploads $uploads,
        private readonly ActivityRecorder $activity, private readonly ReservationNotifications $notifications) {}

    /** Kung bakit hindi maibabalik ang request para ayusin, o null. */
    public function returnBlock(Reservation $reservation): ?string
    {
        return match (true) {
            $reservation->status !== ReservationStatus::UnderReview => 'Only a request that is Under Review can be returned.',
            ! $reservation->user->is_active => 'This resident\'s account is deactivated, so they cannot correct the request.',
            $reservation->cancellationRequests()->pending()->exists() => 'The resident asked to cancel. Review that request first.',
            ! $this->hasSomethingToEdit($reservation) => 'This request has no answers or files to correct. Send a message instead.',
            default => null,
        };
    }

    /** Ibinabalik ang request sa Pending habang naka-lock, may message at notification. */
    public function returnToResident(User $admin, int $reservationId, string $message, string $expectedStatus): void
    {
        DB::transaction(function () use ($admin, $reservationId, $message, $expectedStatus): void {
            $admin = app(AccountEligibility::class)->lock($admin, UserRole::Admin);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);
            if ($reservation->status->value !== $expectedStatus) {
                $this->refuse('The request status changed. Reload the request.');
            }
            $this->refuse($this->returnBlock($reservation));
            $reservation->forceFill(['status' => ReservationStatus::Pending, 'correction_requested_at' => now('UTC'), 'corrected_at' => null])->save();
            $history = $reservation->statusHistories()->create(['from_status' => ReservationStatus::UnderReview, 'to_status' => ReservationStatus::Pending,
                'changed_by' => $admin->id, 'notes' => self::RETURNED, 'resident_message' => $message, 'changed_at' => now('UTC')]);
            $this->notifications->returnedForCorrection($reservation, $history);
        });
    }

    /** Kung bakit hindi mababago ng resident ang request ngayon, o null. */
    public function editBlock(Reservation $reservation): ?string
    {
        return match (true) {
            $reservation->status !== ReservationStatus::Pending => 'The office is already working on this request. Please send a message if something is wrong.',
            ! $this->hasSomethingToEdit($reservation) => 'This request has no answers or files that can be changed here.',
            default => null,
        };
    }

    /**
     * Sine-save ang palit ng resident. Laging galing sa profile ang pangalan, address at iba pang personal na details.
     *
     * @return list<string> what changed
     */
    public function save(User $resident, int $reservationId, Request $request, string $version): array
    {
        $paths = [];
        try {
            return DB::transaction(function () use ($resident, $reservationId, $request, $version, &$paths): array {
                $resident = app(AccountEligibility::class)->lock($resident, UserRole::Resident);
                $reservation = $resident->reservations()->lockForUpdate()->findOrFail($reservationId);
                $this->refuse($this->editBlock($reservation));
                if (! hash_equals($this->fields->version($reservation), $version)) {
                    $this->refuse('This request was changed on another page. Check the details below and save again.');
                }
                $requirements = $reservation->requirementSnapshots()->get();
                $files = $this->uploads->validateFor($request, $requirements, $reservation->attachments()->pluck('reservation_requirement_id')->filter()->all());
                $changes = ['old' => [], 'new' => []];
                if ($reservation->document_template_snapshot) {
                    $input = $request->input('details', []);
                    $changes = $this->fields->apply($reservation, $this->fields->validate($reservation,
                        [...(is_array($input) ? $input : []), ...$this->fields->profileValues($reservation, $resident)]));
                }
                $fileNames = $requirements->whereIn('id', array_keys($files))->pluck('name')->values()->all();
                if ($changes['new'] === [] && $files === []) {
                    $this->refuse('Nothing was changed yet. Change an answer, replace a file, or message the office.');
                }
                $this->uploads->replace($reservation, $requirements, $files, $paths);
                $reservation->forceFill(['corrected_at' => now('UTC')])->save();
                $log = $this->activity->record(ActivityEvents::REQUEST_EDITED, $resident->id, $reservation->id,
                    $changes['old'] === [] ? [] : ['fields' => $changes['old']],
                    [...($changes['new'] === [] ? [] : ['fields' => $changes['new']]), ...($fileNames === [] ? [] : ['files' => $fileNames])]);
                $this->notifications->correctedByResident($reservation, $log);

                return [...array_keys($changes['new']), ...$fileNames];
            });
        } catch (Throwable $exception) {
            $this->uploads->cleanup($paths);
            throw $exception;
        }
    }

    private function hasSomethingToEdit(Reservation $reservation): bool
    {
        return (bool) $reservation->document_template_snapshot || $reservation->requirementSnapshots()->exists();
    }

    private function refuse(?string $message): void
    {
        if ($message !== null) {
            throw ValidationException::withMessages(['correction' => $message]);
        }
    }
}
