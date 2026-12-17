<?php

namespace App\Services;

use App\Enums\ResidencyStatus;
use App\Mail\BrandedEmail;
use App\Models\MessageThread;
use App\Models\Reservation;
use App\Models\ResidencyReview;
use App\Models\User;
use App\Support\EmailContent;
use App\Support\PickupWording;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * The emails residents get besides their in-app notification. Each one is put in the database queue after the
 * business transaction commits and the scheduler sends it within about a minute, so a slow or failing mail server
 * never delays or breaks an office action. Essential emails are always sent; reminders and office-message emails
 * respect the resident's preferences and the daily cap.
 */
class ResidentEmails
{
    public const QUEUE = 'emails';

    private const REMINDER_REASON = 'You received this reminder because you booked an appointment with Barangay Calayo.';

    /** At most one office-message email per conversation in this many minutes. */
    public const MESSAGE_COLLAPSE_MINUTES = 15;

    /** At most this many optional emails (reminders and office messages) per resident in 24 hours. */
    public const OPTIONAL_DAILY_CAP = 5;

    public function residencyDecision(User $resident, ResidencyReview $review): void
    {
        $profile = route('resident.profile.edit').'#residency';
        $email = match ($review->to_status) {
            ResidencyStatus::Approved => new EmailContent('Your Barangay Calayo residency is approved', $this->hello($resident),
                ['The barangay office approved your residency. You can now request barangay documents online.'],
                quote: $review->resident_message, action: 'Request a document', url: route('resident.reservations.create')),
            ResidencyStatus::NeedsCorrection => new EmailContent('Please correct your SmartBarangay profile', $this->hello($resident),
                ['The barangay office reviewed your profile and asks you to correct some details. Update them, then choose "Submit for review" on your profile.'],
                ['Please correct' => implode(', ', array_map(fn ($field) => $field->label(), $review->correctionFields()))],
                $review->resident_message, 'Correct my profile', $profile),
            ResidencyStatus::Rejected => new EmailContent('Your Barangay Calayo residency was not approved', $this->hello($resident),
                ['The barangay office did not approve your residency. You cannot submit new document requests for now.'],
                quote: $review->resident_message, action: 'Open my profile', url: $profile,
                closing: ['If you think this is a mistake, open your profile and choose "Request review again", or visit the barangay office.']),
            default => null,
        };
        if ($email !== null) {
            $this->send($resident, $email);
        }
    }

    /** Essential: after a deactivation the resident cannot sign in, so this email is the only notice. */
    public function accountStatus(User $resident, bool $active): void
    {
        $this->send($resident, $active
            ? new EmailContent('Your SmartBarangay account is active again', $this->hello($resident),
                ['Your SmartBarangay account is active again. You can sign in and use it as before.'], action: 'Sign in', url: route('login'))
            : new EmailContent('Your SmartBarangay account was deactivated', $this->hello($resident),
                ['Your SmartBarangay account was deactivated. Please contact the Barangay Calayo office.'],
                closing: ['You cannot sign in while the account is deactivated. Your existing requests and records are kept.']));
    }

    public function readyForPickup(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Your '.$reservation->service->name.' is ready for pickup', $this->hello($reservation->user),
            [PickupWording::ready($reservation)],
            $this->facts($reservation), action: 'Open my request', url: $this->requestUrl($reservation),
            closing: ['Any fee is paid at the barangay hall.']));
    }

    /** With $ask the email also asks whether the resident will come; both buttons open the question on the request page. */
    public function appointmentTomorrow(Reservation $reservation, bool $ready, bool $ask = false): void
    {
        $answer = fn (string $answer) => route('resident.reservations.show', ['reservation' => $reservation->id, 'coming' => $answer]).'#pickup-plan';
        $this->send($reservation->user, new EmailContent('Reminder: your barangay appointment is tomorrow', $this->hello($reservation->user),
            [$ready ? 'Your document is ready and your appointment is tomorrow. Bring your QR ticket and a valid ID.'
                : 'Your appointment is tomorrow, but your document is still being prepared. Please wait for the Ready for Pickup notice before you visit.'],
            $this->facts($reservation), action: $ask ? 'I\'ll be there' : 'Open my request', url: $ask ? $answer('yes') : $this->requestUrl($reservation),
            closing: $ask ? ['Will you come? Please tell us, so we can print your document in time.'] : [],
            reason: self::REMINDER_REASON, optional: true,
            secondAction: $ask ? 'I can\'t make it' : null, secondUrl: $ask ? $answer('no') : null));
    }

    /** The day before the other day the resident chose. */
    public function pickupDayTomorrow(Reservation $reservation, bool $ready): void
    {
        $this->send($reservation->user, new EmailContent('Reminder: your pickup day is tomorrow', $this->hello($reservation->user),
            [$ready ? 'You told us you will pick up your document tomorrow. Bring your QR ticket and a valid ID.'
                : 'You told us you will pick up your document tomorrow, but it is still being prepared. Please wait for the Ready for Pickup notice before you visit.'],
            $this->facts($reservation), action: 'Open my request', url: $this->requestUrl($reservation), reason: self::REMINDER_REASON, optional: true));
    }

    public function pickupDayClosed(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Please choose another pickup day', $this->hello($reservation->user),
            ['The barangay office is closed on '.$reservation->expected_date->format('l, F j, Y').', the day you chose to pick up your document. Please choose another day.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], action: 'Choose another day', url: $this->requestUrl($reservation).'#pickup-plan'));
    }

    public function reopened(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Your '.$reservation->service->name.' request was reopened', $this->hello($reservation->user),
            [PickupWording::reopened($reservation).'.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], action: 'Open my request', url: $this->requestUrl($reservation)));
    }

    /** The day before-reminder follows later; this one tells the resident which day the office wrote down. */
    public function pickupDaySet(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Your pickup day is '.$reservation->expected_date->format('F j, Y'), $this->hello($reservation->user),
            ['The barangay office will expect you on '.$reservation->expected_date->format('l, F j, Y').'.', 'Come during office hours with your QR ticket and a valid ID.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], action: 'Open my request', url: $this->requestUrl($reservation).'#pickup-plan',
            closing: ['If this day is wrong, please message the office.']));
    }

    public function returnedForCorrection(Reservation $reservation, string $message): void
    {
        $this->send($reservation->user, new EmailContent('Please correct your '.$reservation->service->name.' request', $this->hello($reservation->user),
            ['The barangay office checked your request and needs a correction before it can continue. Your schedule is kept.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], quote: $message,
            action: 'Correct my request', url: route('resident.reservations.edit', $reservation->id)));
    }

    /** The corrected values themselves are never in the email. */
    public function detailsCorrected(Reservation $reservation, string $message, bool $released): void
    {
        $this->send($reservation->user, new EmailContent($released ? 'A new copy of your '.$reservation->service->name.' is ready' : 'Your '.$reservation->service->name.' request was corrected',
            $this->hello($reservation->user), [$message], ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id],
            action: 'Open my request', url: $this->requestUrl($reservation), closing: ['If something is still wrong, please message the office.']));
    }

    public function completed(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Receipt: your '.$reservation->service->name.' was released', $this->hello($reservation->user),
            ['Your document was released at the Barangay Calayo hall. Keep this email as your pickup record.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id, 'Released' => now('Asia/Manila')->format('F j, Y, g:i A')],
            action: 'Open my request', url: $this->requestUrl($reservation),
            closing: ["If this wasn't you, contact the barangay office right away."]));
    }

    /** Rejected, cancelled by the office, closed without release or cancelled as a missed appointment. */
    public function requestEnded(Reservation $reservation, string $outcome, ?string $reason): void
    {
        $this->send($reservation->user, new EmailContent('Your '.$reservation->service->name.' request was '.$outcome, $this->hello($reservation->user),
            ['Your '.$reservation->service->name.' request #'.$reservation->id.' was '.$outcome.'. It will no longer be processed.'],
            quote: $reason, action: 'Open my request', url: $this->requestUrl($reservation),
            closing: ['If you still need the document, you can submit a new request. Questions? Please ask the barangay office.']));
    }

    /**
     * Essential: the office closed the day and cancelled these requests of one resident.
     *
     * @param  Collection<int, Reservation>  $reservations
     */
    public function closedDay(Collection $reservations, string $message): void
    {
        $first = $reservations->first();
        $one = $reservations->count() === 1;
        $this->send($first->user, new EmailContent($one ? 'Your barangay appointment was cancelled' : 'Your barangay appointments were cancelled', $this->hello($first->user),
            [$message], $one ? $this->facts($first) : $reservations->mapWithKeys(fn (Reservation $reservation) => ['Request #'.$reservation->id => $reservation->service->name.', '
                .$reservation->appointment->date->format('F j, Y').', '.$reservation->appointment_time_range])->all(),
            action: 'Book again', url: $one ? route('resident.reservations.book-again', $first->id) : route('resident.reservations.index', ['view' => 'closed']),
            closing: ['Your answers are kept, so you only choose a new schedule and attach your files again. Questions? Please ask the barangay office.']));
    }

    /** Only for a request that stays open on a closed day, or whose session is off. */
    public function scheduleChanged(Reservation $reservation, bool $closed): void
    {
        $this->send($reservation->user, new EmailContent('Your barangay appointment needs a change', $this->hello($reservation->user),
            [$closed ? 'The barangay office will be closed on the day of your appointment.' : 'The session you booked is no longer available.',
                'Your request stays open. Please do not visit on that schedule. The office will contact you.'],
            $this->facts($reservation), action: 'Open my request', url: $this->requestUrl($reservation)));
    }

    /** The email never repeats the message itself; it only says where to read it. */
    public function officeMessage(MessageThread $thread): void
    {
        $about = $thread->reservation ? 'your '.$thread->reservation->service->name.' request #'.$thread->reservation_id : 'your residency';
        $this->send($thread->resident, new EmailContent('New message from Barangay Calayo about '.$about, $this->hello($thread->resident),
            ['The barangay office sent you a message about '.$about.'. Open it to read and reply.'],
            action: 'Read the message', url: $thread->reservation ? $this->requestUrl($thread->reservation).'#messages' : route('resident.profile.edit').'#messages',
            reason: 'You received this email because the barangay office sent you a message.', optional: true),
            'email_office_messages', fn () => RateLimiter::attempt('message-email:'.$thread->id, 1, fn () => true, self::MESSAGE_COLLAPSE_MINUTES * 60));
    }

    private function send(User $resident, EmailContent $content, string $preference = 'email_reminders', ?callable $collapse = null): void
    {
        // Callers may hold a partly selected user (id and name only), so the address and choices are read again.
        $resident = $resident->fresh();
        if (! $resident?->hasVerifiedEmail() || ($content->optional && ! ($resident->is_active && $resident->{$preference}))) {
            return;
        }
        $address = $resident->email;
        DB::afterCommit(function () use ($resident, $address, $content, $collapse): void {
            try {
                if ($content->optional && (($collapse !== null && ! $collapse())
                    || ! RateLimiter::attempt('optional-email:'.$resident->id, self::OPTIONAL_DAILY_CAP, fn () => true, 86400))) {
                    return;
                }
                Mail::to($address)->queue((new BrandedEmail($content))->onConnection('database')->onQueue(self::QUEUE));
            } catch (Throwable $exception) {
                // The action is already saved and shown in the app. Log no address and no message text.
                Log::error('A resident email could not be queued.', ['user_id' => $resident->id, 'exception' => $exception::class]);
            }
        });
    }

    /** @return array<string, string> */
    private function facts(Reservation $reservation): array
    {
        if ($reservation->hasOtherPickupDay()) {
            return ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id,
                'Pickup day' => $reservation->expected_date->format('l, F j, Y')];
        }

        return ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id,
            'Date' => $reservation->appointment->date->format('l, F j, Y'), 'Time' => $reservation->appointment_time_range];
    }

    private function hello(User $resident): string
    {
        return 'Hello '.$resident->name.',';
    }

    private function requestUrl(Reservation $reservation): string
    {
        return route('resident.reservations.show', $reservation->id);
    }
}
