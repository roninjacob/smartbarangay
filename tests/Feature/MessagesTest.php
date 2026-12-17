<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\BrandedEmail;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\User;
use App\Services\MessageThreads;
use App\Support\ManilaDay;
use App\Support\MessageText;
use App\View\Presenters\MessageThreadPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InteractionTestCase;

/** Prompt 08D, step 3: messages between the office and a resident. */
class MessagesTest extends InteractionTestCase
{
    private function fromOffice(string $route, mixed $target, string $body = 'Please bring your ID.'): TestResponse
    {
        return $this->actingAs($this->admin)->post(route($route, $target), ['body' => $body]);
    }

    public function test_both_sides_write_and_read_about_a_request(): void
    {
        $reservation = $this->request('pending');
        $this->fromOffice('admin.reservations.messages.store', $reservation)->assertSessionHasNoErrors()->assertRedirect(route('admin.reservations.show', $reservation).'#messages');
        $this->assertContains('New Message from the Office', $this->titles($this->resident));

        $this->actingAs($this->resident)->get(route('resident.reservations.index'))->assertSee('1 new message from the office');
        $this->get(route('resident.home'))->assertSee('data-attention-item="messages"', false)->assertSee('data-important-notice', false);
        $this->get(route('resident.reservations.show', $reservation))->assertOk()->assertSee('Barangay Calayo Office')->assertDontSee('Office Admin')
            ->assertSee('Please bring your ID.')->assertSee('data-new-message-notice', false);
        // Opening the page reads the message and its notification.
        $this->get(route('resident.reservations.index'))->assertDontSee('data-unread-messages', false);
        $this->assertSame(0, $this->resident->unreadNotifications()->count());
        $this->assertNotContains('messages', $this->residentItems());

        $this->post(route('resident.reservations.messages.store', $reservation), ['body' => 'Which ID?'])->assertSessionHasNoErrors();
        $this->assertContains('New Message from a Resident', $this->titles($this->admin));
        $this->assertSame(1, $this->adminItem('messages'));
        $this->actingAs($this->admin)->get(route('admin.reservations.index'))->assertSee('data-unread-messages', false);
        $this->get(route('admin.reservations.show', $reservation))->assertSee('Which ID?')->assertSee('<b>You</b>', false)->assertSee('No reply needed');
        $colleague = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->actingAs($colleague)->get(route('admin.reservations.show', $reservation))->assertSee('Barangay Calayo Office · Office Admin');
        $this->assertSame(1, $this->adminItem('messages'), 'Read but still waiting for a reply.');

        $this->post(route('admin.messages.handled', MessageThread::sole()))->assertRedirect();
        $this->assertSame(0, $this->adminItem('messages'));
        $logged = AuditLog::where('action', 'like', '%message%')->get();
        $this->assertCount(2, $logged);
        $this->assertStringNotContainsString('Which ID?', $logged->toJson());
    }

    public function test_residents_reach_only_their_own_conversations(): void
    {
        $other = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $foreign = $this->request('pending', resident: $other);
        $this->actingAs($this->resident)->post(route('resident.reservations.messages.store', $foreign), ['body' => 'Hi'])->assertNotFound();
        $this->get(route('resident.reservations.messages.poll', $foreign))->assertNotFound();
        $this->get(route('admin.messages.index'))->assertForbidden();
        $this->post(route('admin.users.messages.store', $this->resident), ['body' => 'Hi'])->assertForbidden();
        $this->fromOffice('admin.users.messages.store', $this->admin)->assertNotFound();
        $this->post(route('logout'));
        $this->post(route('resident.residency.messages.store'), ['body' => 'Hi'])->assertRedirect(route('login'));
        $this->assertSame(0, Message::count());
    }

    /** @return array<string, array{string}> */
    public static function ended(): array
    {
        return ['completed' => ['completed'], 'cancelled, missed or closed' => ['cancelled'], 'rejected' => ['rejected']];
    }

    #[DataProvider('ended')]
    public function test_a_finished_request_closes_its_conversation_for_both_sides(string $status): void
    {
        $reservation = $this->request('pending');
        $this->fromOffice('admin.reservations.messages.store', $reservation)->assertSessionHasNoErrors();
        $reservation->forceFill(['status' => $status])->save();
        $this->fromOffice('admin.reservations.messages.store', $reservation)->assertSessionHasErrors('body');
        $this->actingAs($this->resident)->post(route('resident.reservations.messages.store', $reservation), ['body' => 'Hello'])->assertSessionHasErrors('body');
        $this->get(route('resident.reservations.show', $reservation))->assertSee('This conversation is closed')->assertSee('Please bring your ID.')->assertDontSee('data-message-form', false);
        $this->getJson(route('resident.reservations.messages.poll', $reservation))->assertJson(['open' => false]);
        $this->assertSame(1, Message::count());

        $this->post(route('resident.residency.messages.store'), ['body' => 'About my residency'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('admin.users.show', $this->resident))->assertSee('About my residency');
    }

    public function test_text_is_escaped_limited_and_links_stay_on_this_site(): void
    {
        $own = rtrim(config('app.url'), '/').'/resident/profile';
        $this->fromOffice('admin.users.messages.store', $this->resident, "<script>alert(1)</script>\r\nSee $own. Not https://evil.test/x")->assertSessionHasNoErrors();
        $html = $this->actingAs($this->resident)->get(route('resident.profile.edit'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $html);
        $this->assertStringContainsString('<a href="'.$own.'" rel="noopener">', $html);
        $this->assertStringNotContainsString('href="https://evil.test', $html);
        $this->assertNull(MessageText::parts('http://user@'.parse_url(config('app.url'), PHP_URL_HOST))[0]['href']);
        $this->post(route('resident.residency.messages.store'), ['body' => str_repeat('a', 1001)])->assertSessionHasErrors('body');
        $this->post(route('resident.residency.messages.store'), ['body' => "  \n "])->assertSessionHasErrors('body');
    }

    public function test_ten_messages_in_ten_minutes_per_person_and_conversation(): void
    {
        $reservation = $this->request('pending');
        foreach (range(1, 10) as $number) {
            $this->fromOffice('admin.reservations.messages.store', $reservation, 'Message '.$number)->assertSessionHasNoErrors();
        }
        $this->fromOffice('admin.reservations.messages.store', $reservation)->assertSessionHasErrors(['body' => MessageThreads::waitMessage(600)]);
        $this->assertStringContainsString('Please wait about 10 minutes, then send this one again.', MessageThreads::waitMessage(600));
        $this->assertStringContainsString('about 1 minute,', MessageThreads::waitMessage(5));
        $this->fromOffice('admin.users.messages.store', $this->resident)->assertSessionHasNoErrors();
        $this->travel(11)->minutes();
        $this->fromOffice('admin.reservations.messages.store', $reservation)->assertSessionHasNoErrors();
    }

    public function test_messages_are_a_permanent_record(): void
    {
        $this->fromOffice('admin.users.messages.store', $this->resident);
        $message = Message::sole();
        try {
            $message->forceFill(['body' => 'Changed'])->save();
            $this->fail('A message was edited.');
        } catch (LogicException) {
            $this->assertSame('Please bring your ID.', $message->fresh()->body);
        }
        $this->expectException(LogicException::class);
        $message->delete();
    }

    public function test_the_admin_inbox_lists_unread_then_waiting_then_the_rest(): void
    {
        $write = function (string $name, bool $read, bool $answered): void {
            $resident = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => $name]);
            $this->actingAs($resident)->post(route('resident.residency.messages.store'), ['body' => 'Hello there'])->assertSessionHasNoErrors();
            if ($read) {
                $this->actingAs($this->admin)->get(route('admin.users.show', $resident))->assertOk();
            }
            if ($answered) {
                $this->fromOffice('admin.users.messages.store', $resident, 'Answered.');
            }
            $this->travel(1)->minutes();
        };
        $write('Unread Uma', false, false);
        $write('Waiting Wim', true, false);
        $write('Done Dan', true, true);
        $row = fn (string $name) => '>'.$name.'</a></h3>';
        $this->actingAs($this->admin)->get(route('admin.messages.index'))->assertOk()->assertSeeInOrder([$row('Unread Uma'), $row('Waiting Wim'), $row('Done Dan')], false)
            ->assertSee('1 unread')->assertSee('Awaiting reply');
        $this->get(route('admin.messages.index', ['filter' => 'unread']))->assertSee($row('Unread Uma'), false)->assertDontSee($row('Waiting Wim'), false);
        $this->get(route('admin.messages.index', ['filter' => 'awaiting']))->assertSee($row('Waiting Wim'), false)->assertDontSee($row('Done Dan'), false);
        $this->get(route('admin.messages.index', ['filter' => 'other']))->assertSessionHasErrors('filter');
        $this->assertSame(2, $this->adminItem('messages'));
    }

    public function test_the_open_conversation_refreshes_with_new_messages_only(): void
    {
        $reservation = $this->request('pending');
        $this->fromOffice('admin.reservations.messages.store', $reservation, 'First');
        $this->fromOffice('admin.reservations.messages.store', $reservation, 'Second');
        $first = Message::oldest('id')->value('id');
        $response = $this->actingAs($this->resident)->getJson(route('resident.reservations.messages.poll', [$reservation, 'after' => $first]))->assertOk()
            ->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.parts.0.text', 'Second')->assertJsonPath('messages.0.author', 'Barangay Calayo Office')->assertJsonPath('open', true);
        $this->assertStringNotContainsString('Office Admin', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        // A message is not a change of the request, so it raises no "reload" banner.
        $this->getJson(route('resident.notifications.summary'))->assertOk()->assertJsonPath('items.0.reservation_id', null);
    }

    public function test_notifications_open_the_conversation(): void
    {
        $reservation = $this->request('pending');
        $this->fromOffice('admin.reservations.messages.store', $reservation);
        $this->fromOffice('admin.users.messages.store', $this->resident);
        $open = fn (User $user, bool $request) => $this->actingAs($user)->post(route($user->role->value.'.notifications.open',
            $user->notifications()->get()->first(fn ($notification) => isset($notification->data['reservation_id']) === $request)->id));
        $open($this->resident, true)->assertRedirect(route('resident.reservations.show', $reservation).'#messages');
        $open($this->resident, false)->assertRedirect(route('resident.profile.edit').'#messages');
        $this->actingAs($this->resident)->post(route('resident.residency.messages.store'), ['body' => 'Hello']);
        $open($this->admin, false)->assertRedirect(route('admin.users.show', $this->resident).'#messages');
    }

    public function test_office_message_emails_are_collapsed_and_never_repeat_the_message(): void
    {
        $reservation = $this->request('pending');
        $this->fromOffice('admin.reservations.messages.store', $reservation, 'Private detail');
        $this->fromOffice('admin.reservations.messages.store', $reservation, 'Another one');
        Mail::assertQueued(BrandedEmail::class, 1);
        Mail::assertQueued(BrandedEmail::class, fn (BrandedEmail $mail) => ! str_contains($mail->render(), 'Private detail') && $mail->email->optional);
        $this->travel(16)->minutes();
        $this->fromOffice('admin.reservations.messages.store', $reservation, 'Later');
        Mail::assertQueued(BrandedEmail::class, 2);
        $this->actingAs($this->resident)->post(route('resident.reservations.messages.store', $reservation), ['body' => 'Thanks']);
        Mail::assertQueued(BrandedEmail::class, 2);
    }

    public function test_the_page_wide_sending_limit_also_says_how_long_to_wait(): void
    {
        foreach (range(1, 30) as $number) {
            $this->fromOffice('admin.users.messages.store', $this->resident, '');
        }
        $this->fromOffice('admin.users.messages.store', $this->resident, 'Kept text')->assertRedirect()
            ->assertSessionHasErrors(['body' => MessageThreads::waitMessage(60)])->assertSessionHasInput('body', 'Kept text');
    }

    public function test_messages_are_grouped_by_sender_time_and_philippine_day(): void
    {
        $reservation = $this->request('pending');
        // 11:58 PM on October 28 in the Philippines; the third message is after midnight there (still October 28 in UTC).
        $this->travelTo(CarbonImmutable::parse('2026-10-28 23:54:00', 'Asia/Manila'));
        $send = fn (string $body, int $minutes) => [$this->fromOffice('admin.reservations.messages.store', $reservation, $body)->assertSessionHasNoErrors(), $this->travel($minutes)->minutes()];
        $send('One', 4);
        $send('Two', 3);
        $send('Three', 5);
        $send('Four', 1);
        $send('Five', 0);
        $this->actingAs($this->resident)->post(route('resident.reservations.messages.store', $reservation), ['body' => 'Six'])->assertSessionHasNoErrors();

        $rows = (new MessageThreadPresenter($this->resident, $this->resident, $reservation, MessageThread::sole(), Message::with('sender')->oldest('id')->get(), true))->groupedRows();
        $this->assertSame([true, false, true, false, true, true], array_column($rows, 'head'));
        $this->assertSame(['Yesterday', null, 'Today', null, null, null], array_column($rows, 'dayLabel'));

        $html = $this->get(route('resident.reservations.show', $reservation))->assertOk()->assertSeeInOrder(['<span>Yesterday</span>', 'One', 'Two', '<span>Today</span>', 'Three', 'Six'], false)
            ->assertSee('data-message-jump hidden', false)->assertSee('data-message-count hidden', false)->getContent();
        $this->assertSame(4, substr_count($html, 'class="msg-meta"'));
        $this->travel(30)->days();
        $this->assertSame('Oct 28, 2026', ManilaDay::label(Message::oldest('id')->first()->sent_at));
    }

    public function test_the_resident_page_lists_own_conversations_unread_first(): void
    {
        $read = $this->request('pending');
        $unread = $this->request('pending', '2026-11-03');
        $this->fromOffice('admin.reservations.messages.store', $unread, "<b>Bring</b>\nyour ID");
        $this->fromOffice('admin.reservations.messages.store', $unread, '<b>Second</b> line');
        $this->travel(1)->minutes();
        $this->fromOffice('admin.users.messages.store', $this->resident, 'About your address');
        $this->travel(1)->minutes();
        $this->actingAs($this->resident)->post(route('resident.reservations.messages.store', $read), ['body' => 'Is it ready?']);
        $read->forceFill(['status' => 'completed'])->save();
        $other = User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true]);
        $this->fromOffice('admin.users.messages.store', $other, 'For somebody else');

        $html = $this->actingAs($this->resident)->get(route('resident.messages.index'))->assertOk()
            ->assertSeeInOrder(['Residency review', 'Request #'.$unread->id.' · Clearance', 'Request #'.$read->id.' · Clearance', 'You: Is it ready?', 'Closed'])
            ->assertSee('2 unread')->assertSee('&lt;b&gt;Second&lt;/b&gt; line', false)->assertDontSee('<b>Second</b>', false)->assertDontSee('For somebody else')
            ->assertSee('href="'.route('resident.profile.edit').'#messages"', false)->assertSee('href="'.route('resident.reservations.show', $unread).'#messages"', false)->getContent();
        $this->assertSame(3, substr_count($html, 'data-message-row='));
        $this->assertSame(1, preg_match_all('#ui-badge[^>]*>.*?Closed</span>#s', $html));
        $this->assertStringContainsString(', 2 with new messages</span>', $html);

        // The menu number follows the 30 second update, and opening a conversation reads it.
        $this->getJson(route('resident.notifications.summary'))->assertJsonPath('messages', ['count' => 2, 'label' => 'with new messages']);
        $this->get(route('resident.reservations.show', $unread))->assertOk();
        $this->getJson(route('resident.notifications.summary'))->assertJsonPath('messages.count', 1);
        $this->actingAs($this->admin)->getJson(route('admin.notifications.summary'))->assertJsonPath('messages.count', 1);
    }

    public function test_the_resident_page_has_an_empty_state_and_is_for_residents_only(): void
    {
        $this->get(route('resident.messages.index'))->assertRedirect(route('login'));
        $this->actingAs($this->resident)->get(route('resident.messages.index'))->assertOk()->assertSee('No messages yet')
            ->assertSee('You can message the office from any of your requests or your residency review.')
            ->assertSee('Go to My Requests')->assertSee(route('resident.profile.edit').'#messages', false)->assertDontSee('data-nav-badge', false);
        $this->get(route('admin.messages.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('resident.messages.index'))->assertForbidden();
    }
}
