<?php

namespace Tests\Feature;

use App\Enums\ResidencyPendingReason;
use App\Enums\ResidencyStatus;
use App\Models\AuditLog;
use App\Models\ResidencyResubmission;
use App\Support\ActivityEvents;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractionTestCase;

/** Prompt 08D, steps 1 and 2: corrections, resubmission and safe residency decisions. */
class ResidencyCorrectionLoopTest extends InteractionTestCase
{
    private function saveProfile(array $values = []): TestResponse
    {
        return $this->actingAs($this->resident->refresh())->put(route('resident.profile.update'), ['first_name' => 'Ana', 'last_name' => 'Reyes', 'birthdate' => '1990-05-04',
            'contact_number' => '09171234567', 'address_street' => 'Old Street', ...$values])->assertSessionHasNoErrors();
    }

    private function resubmit(?string $note = null): TestResponse
    {
        return $this->actingAs($this->resident->refresh())->post(route('resident.residency.review.store'), ['note' => $note]);
    }

    public function test_the_whole_correction_loop(): void
    {
        $this->saveProfile();
        $this->decide('needs_correction', 'Your birthdate does not match your ID.', ['birthdate', 'contact_number'])->assertSessionHasNoErrors();
        $review = $this->resident->latestResidencyReview();
        $this->assertSame(['birthdate', 'contact_number'], $review->fields_to_fix);
        $this->assertSame('1990-05-04', $review->profile_snapshot['birthdate']);

        // Resident: pop-up, dashboard banner, highlighted fields.
        $this->actingAs($this->resident->refresh())->get(route('resident.home'))->assertOk()
            ->assertSee('data-important-notice', false)->assertSee('Please Correct Your Profile')->assertSee('Your birthdate does not match your ID.')
            ->assertSee('data-attention-item="correction"', false)->assertSee('Please correct: Birthdate, Contact number.');
        $this->get(route('resident.profile.edit'))->assertOk()->assertSee('data-residency-resubmit', false)->assertSee('Submit for review')
            ->assertSee('data-correction-field="birthdate"', false)->assertSee('data-correction-field="contact_number"', false)
            ->assertDontSee('data-correction-field="last_name"', false)->assertSee('You have not changed anything yet.');

        $this->resubmit()->assertSessionHasErrors('note');
        $this->assertSame(ResidencyStatus::NeedsCorrection, $this->resident->refresh()->residency_status);

        $this->saveProfile(['birthdate' => '1991-05-04', 'contact_number' => '09170000000']);
        $this->assertSame(ResidencyStatus::NeedsCorrection, $this->resident->refresh()->residency_status);
        $this->get(route('resident.profile.edit'))->assertSee('Saved changes: Birthdate, Contact number.');
        $this->resubmit('Fixed, thank you.')->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(ResidencyStatus::Pending, $this->resident->refresh()->residency_status);
        $this->assertSame(ResidencyPendingReason::Resubmitted, $this->resident->pendingReason());
        $this->assertContains('Corrected Profile Resubmitted', $this->titles($this->admin));
        $this->assertSame(1, $this->adminItem('residents_resubmitted'));
        $this->assertSame(0, $this->adminItem('residents_review'));
        $this->assertSame(1, AuditLog::where('action', ActivityEvents::RESIDENCY_RESUBMITTED)->count());

        $this->actingAs($this->admin)->get(route('admin.users.index', ['review' => 'resubmitted']))->assertOk()
            ->assertSee('Ana Reyes')->assertSee('data-pending-reason="resubmitted"', false);
        $this->get(route('admin.users.show', $this->resident))->assertOk()->assertSee('data-residency-changes', false)
            ->assertSee('What changed since the correction request')->assertSee('1990-05-04')->assertSee('1991-05-04')->assertSee('09170000000')
            ->assertSee('Fixed, thank you.')->assertSee('data-decision="approved"', false);

        $this->decide('approved', null)->assertSessionHasNoErrors();
        $this->assertSame(ResidencyStatus::Approved, $this->resident->refresh()->residency_status);
        $this->assertNull($this->resident->pendingReason());
        $this->assertSame(0, $this->adminItem('residents_resubmitted'));
        $this->resubmit('again')->assertSessionHasErrors('note');
    }

    public function test_a_rejected_resident_needs_a_note_and_waits_a_day_before_asking_again(): void
    {
        $this->decide('rejected', 'Not a resident of Calayo.')->assertSessionHasNoErrors();
        $this->actingAs($this->resident->refresh())->get(route('resident.profile.edit'))->assertSee('Request review again');
        $this->resubmit()->assertSessionHasErrors('note');
        $this->resubmit(str_repeat('a', 501))->assertSessionHasErrors('note');
        $this->resubmit('I moved here in May.')->assertSessionHasNoErrors();
        $this->assertSame(ResidencyPendingReason::ReviewRequested, $this->resident->refresh()->pendingReason());
        $this->assertContains('Residency Review Requested Again', $this->titles($this->admin));

        $this->decide('rejected', 'Still no proof.')->assertSessionHasNoErrors();
        $this->resubmit('Please look again.')->assertSessionHasErrors('note');
        $this->get(route('resident.profile.edit'))->assertSee('You can request another review after Oct 29, 2026');
        $this->travel(25)->hours();
        $this->flushSession(); // a day later is a new sign-in (idle sign-out)
        $this->resubmit('Please look again.')->assertSessionHasNoErrors();
        $this->assertSame(2, ResidencyResubmission::count());
    }

    public function test_pending_reasons_separate_new_changed_and_resubmitted(): void
    {
        $this->assertNull($this->resident->pendingReason());
        $this->resident->forceFill(['residency_status' => 'pending', 'residency_reviewed_at' => null, 'residency_reviewed_by' => null])->save();
        $this->assertSame(ResidencyPendingReason::NewAccount, $this->resident->refresh()->pendingReason());
        $this->decide('approved', null);
        $this->saveProfile(['address_street' => 'New Street']);
        $this->assertSame(ResidencyPendingReason::Changed, $this->resident->refresh()->pendingReason());

        // Editing again while waiting tells the admins once for this review round.
        $this->saveProfile(['address_street' => 'Newer Street']);
        $this->saveProfile(['address_street' => 'Newest Street']);
        $this->assertCount(1, array_keys($this->titles($this->admin), 'Profile Updated While in Review', true));
    }

    public function test_the_decision_form_states_the_effect_and_active_requests(): void
    {
        $reservation = $this->request('approved');
        $this->actingAs($this->admin)->get(route('admin.users.show', $this->resident))->assertOk()
            ->assertSee('data-confirm="Reject Ana Reyes?"', false)->assertSee('They will not be able to submit new requests.')
            ->assertSee('Active requests: 1 request (Clearance #'.$reservation->id.', Approved)')->assertSee('They stay open; review them after saving.')
            ->assertSee('Your message is visible to the resident.')->assertSee('data-current-residency="approved"', false);
        $this->decide('rejected', null)->assertSessionHasErrors('resident_message');
        $this->decide('needs_correction', 'Fix it.', ['unknown'])->assertSessionHasErrors('fields_to_fix.0');
        $this->decide('needs_correction', 'Fix it.')->assertSessionHasNoErrors();
        $this->assertSame(['other'], $this->resident->refresh()->latestResidencyReview()->fields_to_fix);
    }

    public function test_rejection_keeps_active_requests_open_and_warns_both_sides(): void
    {
        $active = $this->request('ready_for_pickup', '2026-10-28');
        $done = $this->request('completed', '2026-10-20');
        $scan = fn () => $this->actingAs($this->admin)->postJson('/admin/qr-verification', ['payload' => $active->qrTicket->encodedPayload()])->assertOk()->json();
        $before = $scan();
        $this->assertArrayNotHasKey('residency_warning', $before['reservation']);
        $this->decide('rejected', 'Not a resident.')->assertSessionHasNoErrors();

        $this->assertSame('ready_for_pickup', $active->refresh()->status->value);
        $this->assertSame(1, $this->adminItem('rejected_residents'));
        $this->get(route('admin.reservations.index', ['followup' => 'rejected_resident']))->assertOk()
            ->assertSee(route('admin.reservations.show', $active))->assertDontSee(route('admin.reservations.show', $done).'"', false);
        $this->get(route('admin.reservations.show', $active))->assertSee('data-residency-rejected', false)->assertSee('rejected on October 28, 2026');
        $this->get(route('admin.reservations.show', $done))->assertDontSee('data-residency-rejected', false);

        // The admin window warns; the outcome itself does not change.
        $after = $scan();
        $this->assertStringContainsString('Residency rejected on October 28, 2026', $after['reservation']['residency_warning']);
        unset($after['reservation']['residency_warning']);
        $this->assertSame($before, $after);

        $this->actingAs($this->resident->refresh())->get(route('resident.reservations.show', $active))
            ->assertSee('data-residency-rejected', false)->assertSee('Request review again');
        $this->get(route('resident.reservations.show', $done))->assertDontSee('data-residency-rejected', false);
    }

    public function test_only_the_newest_history_row_is_emphasized(): void
    {
        $this->decide('needs_correction');
        $this->travel(10)->minutes();
        $this->decide('approved', null);
        $this->travel(10)->minutes();
        $this->decide('rejected', 'Not a resident.');
        $html = $this->get(route('admin.users.show', $this->resident))->assertOk()->getContent();
        $list = strstr(strstr($html, 'aria-label="Residency decision history"'), '</ol>', true);
        $this->assertSame(1, substr_count($list, 'is-current'));
        $this->assertSame(1, substr_count($list, 'rv-timeline-badge'));
        $this->assertStringContainsString('<h3>'.ResidencyStatus::Rejected->label().' <span class="rv-timeline-badge">Current</span></h3>', $list);
        $this->assertStringContainsString('<h3>'.ResidencyStatus::Approved->label().'</h3>', $list);

        // After the resident asks again, the decision is no longer the current status.
        $this->resubmit('Please look again.');
        $this->actingAs($this->admin)->get(route('admin.users.show', $this->resident))->assertSee('Latest decision')
            ->assertSee('data-current-residency="pending"', false);
        $this->assertStringNotContainsString('.rv-timeline > li:last-child > .rv-timeline-dot', file_get_contents(resource_path('css/requests.css')).file_get_contents(resource_path('css/motion.css')));
    }
}
