<?php

namespace App\View\Presenters;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Service;
use App\Models\User;
use App\Support\ServiceFee;
use Illuminate\Support\Collection;

/**
 * Mga salita at link ng public landing page. Sumusunod sa rules ng app ang lahat ng sinasabi tungkol sa request, at
 * walang office hours, phone number o email: ang bukas na araw ay ang nasa booking calendar.
 */
final class LandingPresenter
{
    public const NAV = ['services' => 'Services', 'how-it-works' => 'How it works', 'prepare' => 'What to prepare', 'qr-pickup' => 'QR pickup', 'faq' => 'FAQ'];

    private const FLOW = [ReservationStatus::Pending, ReservationStatus::UnderReview, ReservationStatus::Approved, ReservationStatus::ReadyForPickup, ReservationStatus::Completed];

    public function __construct(private readonly ?User $viewer, private readonly int $daysAhead) {}

    public function signedIn(): bool
    {
        return $this->viewer !== null;
    }

    public function entryUrl(): string
    {
        return $this->viewer ? route($this->viewer->entryRouteName()) : route('login');
    }

    public function entryLabel(): string
    {
        return $this->verified() ? 'Go to Dashboard' : 'Verify Email';
    }

    public function requestsUrl(): string
    {
        return $this->verified() ? route($this->resident() ? 'resident.reservations.index' : 'admin.reservations.index') : $this->entryUrl();
    }

    public function requestsLabel(): string
    {
        return $this->resident() ? 'View My Requests' : 'View Reservations';
    }

    /**
     * Saan pupunta ang "Request a document": wizard para sa verified na resident, listahan para kay admin, kung hindi
     * ay sign in.
     */
    public function startUrl(): string
    {
        return $this->verified() ? route($this->resident() ? 'resident.reservations.create' : 'admin.reservations.index') : $this->entryUrl();
    }

    public function serviceLinkLabel(): string
    {
        return $this->viewer && ! $this->resident() ? 'View reservations' : 'Request this';
    }

    /** "Free", isang amount, o null kapag wala pang fee na naka-record. */
    public function fee(Service $service): ?string
    {
        return $service->fee_amount === null ? null : ((float) $service->fee_amount === 0.0 ? 'Free' : ServiceFee::format($service->fee_amount));
    }

    /** May cards na dalawang column ang lapad, para walang butas ang three-column grid ng services. */
    public function isFeatured(int $index, int $count): bool
    {
        $featured = $count >= 3 ? (3 - $count % 3) % 3 : 0;
        if ($featured === 0 && $count >= 6) {
            $featured = 3;
        }

        return $index < $featured * 2 && $index % 2 === 0;
    }

    /** Mga status na dinaraanan ng ticket sa hero. */
    public function previewStatuses(): Collection
    {
        return collect(array_slice(self::FLOW, 0, 4))->map(fn (ReservationStatus $status) => ['label' => $status->label(), 'tone' => $status->value]);
    }

    /** @return list<array{label: string, title: string, text: string, icon: string, you: string, office: string, tip: string}> */
    public function steps(): array
    {
        return [
            ['label' => 'Sign up', 'title' => 'Register and verify your email', 'icon' => 'account',
                'text' => 'Create a Resident account, then open the link sent to your email address.',
                'you' => 'Enter your name, birthdate, contact number and sitio in Calayo.',
                'office' => 'Nothing yet. The system sends the verification link.',
                'tip' => 'No email? Look in your spam folder, or send the link again.'],
            ['label' => 'Residency', 'title' => 'The office confirms your residency', 'icon' => 'users',
                'text' => 'The barangay office reviews your profile once. New requests open after it is approved.',
                'you' => 'Check that your name and sitio are complete and correct.',
                'office' => 'Approves your profile, or tells you what to correct.',
                'tip' => 'You are notified as soon as there is a decision.'],
            ['label' => 'Book', 'title' => 'Choose a service and schedule', 'icon' => 'calendar',
                'text' => 'Fill in the details, upload the requirements and pick an open day and session.',
                'you' => 'Follow four short steps, then review everything before you submit.',
                'office' => 'Opens the days and the number of slots shown in the calendar.',
                'tip' => "You can book up to {$this->daysAhead} days ahead."],
            ['label' => 'Pick up', 'title' => 'Track it, then pick it up', 'icon' => 'qr',
                'text' => 'Follow the status in your account. Go to the barangay hall when it is Ready for Pickup.',
                'you' => 'Bring your QR ticket and a valid ID.',
                'office' => 'Scans your ticket, records any fee and hands over the document.',
                'tip' => 'No printer needed. Your phone can show the ticket.'],
        ];
    }

    /** @return list<array{status: ReservationStatus, icon: string, meaning: string, you: string}> */
    public function statuses(): array
    {
        return array_map(fn (ReservationStatus $status, array $words) => ['status' => $status, 'icon' => $words[0], 'meaning' => $words[1], 'you' => $words[2]], self::FLOW, [
            ['document', 'Submitted and waiting for review.', 'You can still change your answers and files, or cancel the request yourself.'],
            ['search', 'The barangay office is reviewing your request.', 'Wait for the result. If something needs fixing, the office returns it with a message and your schedule is kept.'],
            ['check', 'Approved. Your QR ticket is issued.', 'See your ticket under QR tickets. Wait for Ready for Pickup before you go.'],
            ['bag', 'Your document is ready to collect.', 'Come on your appointment day with your QR ticket and a valid ID. Pay any fee at the office.'],
            ['check-circle', 'Document released. The request is closed.', 'Keep your document safe. You can request another one anytime.'],
        ]);
    }

    /** @return list<array{title: string, text: string, icon: string}> */
    public function checklist(): array
    {
        return [
            ['title' => 'An email you can open', 'text' => 'For the verification link and important updates.', 'icon' => 'mail'],
            ['title' => 'Your correct details', 'text' => 'Full name, birthdate, contact number and sitio.', 'icon' => 'edit'],
            ['title' => 'Clear copies of the requirements', 'text' => 'PDF, JPG or PNG, up to 5 MB for each file.', 'icon' => 'upload'],
            ['title' => 'A valid ID for pickup', 'text' => 'Bring it to the barangay hall with your QR ticket.', 'icon' => 'account'],
            ['title' => 'The fee, if there is one', 'text' => 'Paid at the office. It is shown on every service.', 'icon' => 'cash'],
        ];
    }

    /** @return list<array{title: string, text: string, icon: string}> */
    public function goodToKnow(): array
    {
        return [
            ['title' => "Book up to {$this->daysAhead} days ahead", 'icon' => 'calendar', 'text' => 'The calendar shows only the days and sessions the office has opened, with the slots left.'],
            ['title' => 'Pay at the barangay hall', 'icon' => 'cash', 'text' => 'There is no online payment. Your request keeps the fee it had on the day you submitted it.'],
            ['title' => 'Message the office', 'icon' => 'chat', 'text' => 'Ask about your request from its own page. The answers stay together in your account.'],
            ['title' => 'You are told each time', 'icon' => 'bell', 'text' => 'You get a notification when the status changes, and an email when your document is ready.'],
            ['title' => 'Your files stay private', 'icon' => 'lock', 'text' => 'Uploads and certificates have no public link. Only you and the authorized administrators of the office can open them.'],
            ['title' => 'One at a time', 'icon' => 'document', 'text' => 'You can have one active request for each service. Request it again once the first is finished.'],
        ];
    }

    /** @return array<string, string> */
    public function faqTopics(): array
    {
        return ['account' => 'Account', 'request' => 'Requests', 'payment' => 'Payment', 'pickup' => 'Pickup'];
    }

    /** @return list<array{topic: string, question: string, answer: string}> */
    public function faqs(): array
    {
        return array_map(fn (array $item) => array_combine(['topic', 'question', 'answer'], $item), [
            ['account', 'Who can register?', 'Residents of Barangay Calayo can create a Resident account on this site and verify their email. Admin accounts are not created through public registration.'],
            ['account', 'Why do I need residency approval?', 'Documents are issued to Barangay Calayo residents. The office reviews your profile first, and may ask for corrections. You can submit requests once your residency is approved.'],
            ['account', 'Is my information safe?', 'Only you and the authorized administrators of the barangay office can see it. Your QR ticket holds a random code, not your personal details. Read the Privacy Notice for the full explanation.'],
            ['request', 'Can I change my request after I submit it?', 'Yes, while it is Pending. You can change your answers and replace your files. If the office finds something to correct during review, it returns the request to you and your schedule is kept.'],
            ['request', 'Can I cancel a request?', 'While it is Pending, you can cancel it yourself. When it is Under Review, Approved or Ready for Pickup, you can ask the office to cancel it, and they review the request. This is not possible after a payment is recorded, the final document is prepared, or you have checked in.'],
            ['request', 'What days can I choose?', "Any open day in the calendar, up to {$this->daysAhead} days ahead. The office sets the days, the sessions and the number of slots, so a full or closed day cannot be chosen."],
            ['payment', 'Do I pay online?', 'No. If the service has a fee, you pay at the barangay office and the admin records the payment. Paid services must be paid before the request can be completed. Free services need no payment.'],
            ['pickup', 'When do I get my QR ticket?', 'As soon as your request is approved. It appears in your account under QR tickets. Bring it when your request is Ready for Pickup.'],
            ['pickup', 'Do I need to print the ticket?', 'No. You can show it on your phone with the brightness up. You can also print it on one page if you prefer paper.'],
            ['pickup', 'What if I miss my schedule?', 'Your request is not cancelled automatically. It stays Ready for Pickup, and the office may note the missed visit. You can still check in later with your QR ticket.'],
        ]);
    }

    private function verified(): bool
    {
        return $this->viewer !== null && $this->viewer->hasVerifiedEmail();
    }

    private function resident(): bool
    {
        return $this->viewer?->role === UserRole::Resident;
    }
}
