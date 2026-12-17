<?php

namespace App\View\Presenters;

use App\Models\Service;
use Illuminate\Support\Str;

/**
 * The New request wizard header and the service cards of step 1 (06D). Completed steps link back to their
 * existing GET routes, which keep their own draft checks; display only, no queries.
 */
final class ReservationWizardPresenter
{
    private const STEPS = [
        1 => ['label' => 'Service', 'icon' => 'document', 'route' => 'resident.reservations.create'],
        2 => ['label' => 'Requirements', 'icon' => 'bag', 'route' => 'resident.reservations.requirements'],
        3 => ['label' => 'Schedule', 'icon' => 'calendar', 'route' => 'resident.reservations.schedule'],
        4 => ['label' => 'Review', 'icon' => 'check-circle', 'route' => 'resident.reservations.confirm'],
    ];

    /** Show the service search when the list is long enough to need it. */
    public const SEARCH_FROM = 6;

    /** @param  ?int  $bookAgainOf  the cancelled request this one is booked again from */
    public function __construct(private readonly int $step, private readonly ?int $bookAgainOf = null) {}

    /** What is left to do when booking again, for steps 2 to 4. */
    public function bookAgainNote(): ?string
    {
        return $this->bookAgainOf === null ? null : match ($this->step) {
            2 => 'Your details from request #'.$this->bookAgainOf.' are filled in. Please check them, then continue.',
            3 => 'Your details from request #'.$this->bookAgainOf.' are filled in. Just choose a new schedule.',
            4 => 'Please check your details from request #'.$this->bookAgainOf.' before you submit.',
            default => null,
        };
    }

    /** Files belong to the request they were sent with, so a new request needs them again. */
    public function filesAgainNote(): ?string
    {
        return $this->bookAgainOf === null ? null
            : 'Please attach your files again. Files from request #'.$this->bookAgainOf.' stay with that request and cannot be reused, so the office always checks a current copy.';
    }

    public function step(): int
    {
        return $this->step;
    }

    public function total(): int
    {
        return count(self::STEPS);
    }

    public function icon(): string
    {
        return self::STEPS[$this->step]['icon'];
    }

    /** The question of the step, in the banner. */
    public function heading(bool $hasForm): string
    {
        return match ($this->step) {
            1 => 'Which document do you need?',
            2 => $hasForm ? 'What to bring and your information' : 'What to bring',
            3 => 'When will you come?',
            default => 'Check everything, then submit',
        };
    }

    /** One line under the question: what to do now. */
    public function lead(?string $service): string
    {
        return match ($this->step) {
            1 => 'Tap one document, then Continue. The fee and what to bring are on each card.',
            2 => 'Get these ready for your '.$service.'. You attach the files in the last step.',
            3 => 'Tap a day, then a session, for your '.$service.'.',
            default => 'Attach your files and submit. The office reviews your request first, so submitting does not mean it is approved.',
        };
    }

    /** Steps 1 and 2 show the choices so far beside the form; the calendar and the review need the full width. */
    public function showsSummary(): bool
    {
        return $this->step <= 2;
    }

    /** @return list<array{number: int, label: string, icon: string, state: string, url: ?string}> */
    public function steps(): array
    {
        return array_map(fn (int $number) => [
            'number' => $number, 'label' => self::STEPS[$number]['label'], 'icon' => self::STEPS[$number]['icon'],
            'state' => $number < $this->step ? 'done' : ($number === $this->step ? 'current' : 'todo'),
            'url' => $number < $this->step ? route(self::STEPS[$number]['route']) : null,
        ], array_keys(self::STEPS));
    }

    /** The reviewed fee snapshot in words for the review step ("Free", "₱50.00"). */
    public function fee(?string $amount): string
    {
        return ResidentRequestCopy::fee($amount);
    }

    /**
     * One service card of step 1: fee in words ("Free", "₱50.00"), what to bring, and why it cannot be chosen
     * (no fee configured, or the existing active-request rule).
     */
    public function service(Service $service, ?int $activeRequest): array
    {
        $requirements = $service->serviceRequirements;

        return [
            'fee' => ResidentRequestCopy::fee($service->fee_amount, 'Fee not set yet'),
            'free' => $service->fee_amount !== null && (float) $service->fee_amount === 0.0,
            'needs' => $requirements->isEmpty() ? 'No files needed' : $requirements->pluck('name')->join(', '),
            'needsCount' => $requirements->count(),
            'blocked' => $service->fee_amount === null ? 'Not available yet — contact the barangay office.' : null,
            'activeRequest' => $activeRequest,
            'search' => Str::lower($service->name.' '.$service->description),
        ];
    }
}
