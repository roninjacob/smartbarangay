<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * "Book again": draft ng New request na may parehong service at sagot ng na-cancel na request. Kapag walang nagbago,
 * pipili na lang ng bagong schedule ang resident; kung may nagbago, ire-review muna niya ang mga sagot. Dumadaan pa rin
 * sa parehong checks. Hindi kinokopya ang files, kaya ia-attach ulit.
 */
class BookAgainDraft
{
    public function __construct(private readonly ReservationDocumentInformation $information, private readonly RequirementChecklist $checklist) {}

    /** Nandito lang ang na-review na parts kapag puwede nang dumiretso sa schedule (requirements_reviewed). */
    public function build(User $resident, Reservation $cancelled, Service $service, ?DocumentTemplate $template): array
    {
        $profile = $this->information->profile($resident);
        $answers = $this->answers($cancelled, $template);
        $draft = ['resident_id' => $resident->id, 'service_id' => $service->id, 'offered_fee' => $service->fee_amount,
            'book_again_of' => $cancelled->id, 'document_answers' => $answers];
        $signature = $this->checklist->signature($service->id, $service->serviceRequirements);
        if ($cancelled->fee_snapshot !== $service->fee_amount || ! hash_equals($signature, $this->oldSignature($cancelled))) {
            return $draft;
        }
        try {
            $answers = $this->information->validate($template, $answers, $profile);
        } catch (ValidationException) {
            return $draft;
        }

        return [...$draft, 'document_signature' => $this->information->signature($template), 'document_answers' => $answers, 'document_profile' => $profile,
            'requirement_signature' => $signature, 'reviewed_fee' => $service->fee_amount, 'requirements_reviewed' => true];
    }

    /**
     * Lumang sagot sa mga tanong ngayon: parehong tanong, o tanong na may parehong pangalan sa mas bagong setup.
     *
     * @return array<int, string>
     */
    private function answers(Reservation $cancelled, ?DocumentTemplate $template): array
    {
        $old = $cancelled->documentAnswers->filter(fn ($answer) => ($answer->field_snapshot['source'] ?? null) === 'custom' && $answer->answer !== null);
        $byId = $old->keyBy('document_field_id');
        $byName = $old->keyBy(fn ($answer) => $answer->field_snapshot['name'] ?? '');

        return ($template?->fields ?? collect())->where('source', 'custom')
            ->mapWithKeys(fn ($field) => [$field->id => ($byId[$field->id] ?? $byName[$field->field_name] ?? null)?->answer])
            ->filter(fn (?string $answer) => $answer !== null)->all();
    }

    /**
     * Checklist na na-review ng resident sa lumang request; ire-review ulit ang lumang request na walang naka-save na
     * requirements.
     */
    private function oldSignature(Reservation $cancelled): string
    {
        return $cancelled->requirements_snapshotted_at === null ? '' : $this->checklist->signature($cancelled->service_id,
            $cancelled->requirementSnapshots->map(fn ($item) => (object) ['id' => $item->service_requirement_id, 'name' => $item->name,
                'description' => $item->description, 'is_required' => $item->is_required]));
    }
}
