<?php

namespace App\View\Presenters;

use App\Models\Service;
use App\Support\ServiceFee;
use Illuminate\Support\Str;

/**
 * Guided "Service setup": apat na steps (existing page bawat isa), checklist at "Ready / Needs" label, galing sa
 * ServiceSetupStatus. Walang query: controller ang naghahanda ng status array.
 */
final class ServiceSetupPresenter
{
    public const STEPS = [
        1 => ['label' => 'Details & fee', 'hint' => 'Name the service and set its fee.'],
        2 => ['label' => 'Requirements', 'hint' => 'List the files residents upload when they request it.'],
        3 => ['label' => 'Document', 'hint' => 'Upload the certificate PDF and place the resident’s details on it.'],
        4 => ['label' => 'Review & publish', 'hint' => 'Check everything, preview the certificate and publish.'],
    ];

    public function __construct(private readonly ?Service $service, private readonly ?array $status, public readonly int $current) {}

    public static function forNew(): self
    {
        return new self(null, null, 1);
    }

    public function service(): ?Service
    {
        return $this->service;
    }

    public function title(): string
    {
        return $this->service?->name ?? 'New service';
    }

    public function hint(): string
    {
        return self::STEPS[$this->current]['hint'];
    }

    public function stepLabel(): string
    {
        return 'Step '.$this->current.' of 4 · '.self::STEPS[$this->current]['label'];
    }

    /** @return list<array{number: int, label: string, url: ?string, state: string, current: bool}> */
    public function steps(): array
    {
        $steps = [];
        foreach (self::STEPS as $number => $step) {
            $steps[] = ['number' => $number, 'label' => $step['label'], 'url' => $this->url($number),
                'current' => $number === $this->current,
                'state' => $number === $this->current ? 'current' : ($this->done($number) ? 'done' : 'todo')];
        }

        return $steps;
    }

    public function url(int $step): ?string
    {
        if (! $this->service) {
            return $step === 1 ? route('admin.services.create') : null;
        }

        return match ($step) {
            1 => route('admin.services.edit', $this->service),
            2 => route('admin.services.requirements.index', $this->service),
            3 => route('admin.services.document-configuration.index', $this->service),
            4 => route('admin.services.certificates.index', $this->service),
        };
    }

    public function previousUrl(): ?string
    {
        return $this->current > 1 ? $this->url($this->current - 1) : null;
    }

    public function nextUrl(): ?string
    {
        return $this->current < 4 ? $this->url($this->current + 1) : null;
    }

    public function nextLabel(): string
    {
        return $this->current < 4 ? 'Continue to '.Str::lower(self::STEPS[$this->current + 1]['label']) : 'Back to services';
    }

    public function done(int $step): bool
    {
        if (! $this->status) {
            return false;
        }

        return match ($step) {
            1 => $this->status['fee'],
            2 => $this->status['requirements'] > 0,
            3 => $this->status['document'] === 'ready',
            4 => $this->ready() && $this->service->is_active,
        };
    }

    /** @return list<string> */
    public function missing(): array
    {
        if (! $this->status) {
            return ['fee', 'requirements', 'document'];
        }

        return array_keys(array_filter([
            'fee' => ! $this->status['fee'],
            'requirements' => $this->status['requirements'] === 0,
            'document' => $this->status['document'] !== 'ready',
        ]));
    }

    public function ready(): bool
    {
        return $this->missing() === [];
    }

    public function readinessLabel(): string
    {
        return $this->ready() ? 'Ready' : 'Needs: '.implode(' / ', $this->missing());
    }

    public function publishBlock(): ?string
    {
        return match (true) {
            ! ($this->status['fee'] ?? false) => 'Set a fee first. Use 0.00 for a free service.',
            $this->status['document'] === 'attention' => 'Fix the document setup before publishing.',
            $this->status['document'] === 'ready' && $this->status['officials'] !== [] => 'Set the missing official names before publishing.',
            default => null,
        };
    }

    public function activationWarning(): ?string
    {
        if ($block = $this->publishBlock()) {
            return $block;
        }

        return $this->ready() ? null : 'Confirm this setup before publishing. '
            .($this->status['requirements'] === 0 ? 'No upload requirements. ' : '')
            .($this->status['document'] !== 'ready' ? 'Certificates will be processed manually.' : '');
    }

    /** @return list<array{label: string, done: bool, detail: string, url: ?string}> */
    public function checklist(): array
    {
        $status = $this->status;
        $count = $status['requirements'] ?? 0;

        return [
            ['label' => 'Name and fee', 'done' => (bool) ($status['fee'] ?? false), 'url' => $this->url(1),
                'detail' => $status && $status['fee'] ? ServiceFee::format($this->service->fee_amount) : 'Set the fee (0.00 if it is free)'],
            ['label' => 'Requirements', 'done' => $count > 0, 'url' => $this->url(2),
                'detail' => $count > 0 ? $count.' '.Str::plural('file', $count).' to upload' : 'None yet: add the files residents upload'],
            ['label' => 'Certificate', 'done' => ($status['document'] ?? null) === 'ready', 'url' => $this->url(3),
                'detail' => $this->documentDetail()],
            ['label' => 'Published', 'done' => (bool) $this->service?->is_active, 'url' => $this->url(4),
                'detail' => $this->service?->is_active ? 'Residents can request it' : 'Hidden from residents'],
        ];
    }

    /** Warning kapag may pangalan ng official ang certificate na wala pa sa Settings (hinihintay ito ng finalize). */
    public function officialsWarning(): ?string
    {
        $missing = $this->status['officials'] ?? [];

        return $missing === [] ? null : 'This certificate prints the '.implode(' and ', $missing).' name, which is not set yet. '
            .'Certificates cannot be finalized until it is saved in Settings.';
    }

    /** Inuulit ng checklist ang warning sa bawat step maliban sa Review, na may sariling card. */
    public function checklistOfficialsWarning(): ?string
    {
        return $this->current === 4 ? null : $this->officialsWarning();
    }

    public function officialsUrl(): string
    {
        return route('admin.settings.edit').'#barangay-officials';
    }

    public function documentDetail(): string
    {
        return match ($this->status['document'] ?? 'missing') {
            'ready' => 'Filled in automatically with the resident’s details',
            'inactive' => 'Set up but switched off',
            'attention' => 'The certificate PDF changed: review the document',
            default => ($this->status['pdf'] ?? false) ? 'PDF uploaded: add and place the details' : 'No certificate PDF yet',
        };
    }

    public function workflow(): string
    {
        return $this->status['workflow'] ?? 'Fee setup required';
    }
}
