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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Emails sa residents bukod sa in-app notification. Nilalagay sa database queue pagkatapos ng commit at ipinapadala ng
 * scheduler sa loob ng mga isang minuto, kaya hindi naaantala ang office action kapag mabagal ang mail server. Laging
 * pinapadala ang essential emails; ang reminders at office messages ay sumusunod sa preferences at daily cap ng
 * resident.
 */
class ResidentEmails
{
    public const QUEUE = 'emails';

    private const REMINDER_REASON = 'You received this reminder because you booked an appointment with Barangay Calayo.';

    /** Hanggang isang office-message email lang bawat conversation sa loob ng ganitong minutes. */
    public const MESSAGE_COLLAPSE_MINUTES = 15;

    /** Hanggang ganito karaming optional emails (reminders at office messages) bawat resident sa 24 oras. */
    public const OPTIONAL_DAILY_CAP = 5;

    /** Email ng residency decision. */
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

    /** Essential: pagkatapos ma-deactivate, hindi na makakapag-sign in ang resident kaya ito lang ang notice. */
    public function accountStatus(User $resident, bool $active): void
    {
        $this->send($resident, $active
            ? new EmailContent('Your SmartBarangay account is active again', $this->hello($resident),
                ['Your SmartBarangay account is active again. You can sign in and use it as before.'], action: 'Sign in', url: route('login'))
            : new EmailContent('Your SmartBarangay account was deactivated', $this->hello($resident),
                ['Your SmartBarangay account was deactivated. Please contact the Barangay Calayo office.'],
                closing: ['You cannot sign in while the account is deactivated. Your existing requests and records are kept.']));
    }

    /** Email na ready na ang document. */
    public function readyForPickup(Reservation $reservation): void
    {
        $subject = PickupWording::payBeforePrinting($reservation) ? ' is ready for payment' : ' is ready for pickup';
        $this->send($reservation->user, new EmailContent('Your '.$reservation->service->name.$subject, $this->hello($reservation->user),
            [PickupWording::ready($reservation)],
            $this->facts($reservation), action: 'Open my request', url: $this->requestUrl($reservation),
            closing: ['Any fee is paid at the barangay hall.']));
    }

    /**
     * Kapag $ask, tinatanong din ng email kung darating ang resident; parehong button ay bumubukas sa tanong sa request
     * page.
     */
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

    /** Isang araw bago ang ibang araw na pinili ng resident. */
    public function pickupDayTomorrow(Reservation $reservation, bool $ready): void
    {
        $this->send($reservation->user, new EmailContent('Reminder: your pickup day is tomorrow', $this->hello($reservation->user),
            [$ready ? 'You told us you will pick up your document tomorrow. Bring your QR ticket and a valid ID.'
                : 'You told us you will pick up your document tomorrow, but it is still being prepared. Please wait for the Ready for Pickup notice before you visit.'],
            $this->facts($reservation), action: 'Open my request', url: $this->requestUrl($reservation), reason: self::REMINDER_REASON, optional: true));
    }

    /** Email na isinara ang araw na pinili para kumuha. */
    public function pickupDayClosed(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Please choose another pickup day', $this->hello($reservation->user),
            ['The barangay office is closed on '.$reservation->expected_date->format('l, F j, Y').', the day you chose to pick up your document. Please choose another day.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], action: 'Choose another day', url: $this->requestUrl($reservation).'#pickup-plan'));
    }

    /** Email na binuksan ulit ang request. */
    public function reopened(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Your '.$reservation->service->name.' request was reopened', $this->hello($reservation->user),
            [PickupWording::reopened($reservation).'.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], action: 'Open my request', url: $this->requestUrl($reservation)));
    }

    /** Susunod pa ang reminder bago ang araw; ito ay nagsasabi kung anong araw ang isinulat ng office. */
    public function pickupDaySet(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Your pickup day is '.$reservation->expected_date->format('F j, Y'), $this->hello($reservation->user),
            ['The barangay office will expect you on '.$reservation->expected_date->format('l, F j, Y').'.', 'Come during office hours with your QR ticket and a valid ID.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], action: 'Open my request', url: $this->requestUrl($reservation).'#pickup-plan',
            closing: ['If this day is wrong, please message the office.']));
    }

    /** Email na ibinalik ang request para ayusin. */
    public function returnedForCorrection(Reservation $reservation, string $message): void
    {
        $this->send($reservation->user, new EmailContent('Please correct your '.$reservation->service->name.' request', $this->hello($reservation->user),
            ['The barangay office checked your request and needs a correction before it can continue. Your schedule is kept.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id], quote: $message,
            action: 'Correct my request', url: route('resident.reservations.edit', $reservation->id)));
    }

    /** Hindi kailanman nasa email ang mismong naitamang values. */
    public function detailsCorrected(Reservation $reservation, string $message, bool $released): void
    {
        $this->send($reservation->user, new EmailContent($released ? 'A new copy of your '.$reservation->service->name.' is ready' : 'Your '.$reservation->service->name.' request was corrected',
            $this->hello($reservation->user), [$message], ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id],
            action: 'Open my request', url: $this->requestUrl($reservation), closing: ['If something is still wrong, please message the office.']));
    }

    /** Email na naibigay na ang document. */
    public function completed(Reservation $reservation): void
    {
        $this->send($reservation->user, new EmailContent('Receipt: your '.$reservation->service->name.' was released', $this->hello($reservation->user),
            ['Your document was released at the Barangay Calayo hall. Keep this email as your pickup record.'],
            ['Document' => $reservation->service->name, 'Request' => '#'.$reservation->id, 'Released' => now('Asia/Manila')->format('F j, Y, g:i A')],
            action: 'Open my request', url: $this->requestUrl($reservation),
            closing: ["If this wasn't you, contact the barangay office right away."]));
    }

    /** Rejected, kina-cancel ng office, isinara nang hindi na-release, o kina-cancel dahil hindi dumating. */
    public function requestEnded(Reservation $reservation, string $outcome, ?string $reason): void
    {
        $this->send($reservation->user, new EmailContent('Your '.$reservation->service->name.' request was '.$outcome, $this->hello($reservation->user),
            ['Your '.$reservation->service->name.' request #'.$reservation->id.' was '.$outcome.'. It will no longer be processed.'],
            quote: $reason, action: 'Open my request', url: $this->requestUrl($reservation),
            closing: ['If you still need the document, you can submit a new request. Questions? Please ask the barangay office.']));
    }

    /**
     * Essential: isinara ng office ang araw at kina-cancel ang mga request ng isang resident.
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

    /** Para lang sa request na nananatiling bukas sa saradong araw, o naka-off ang session. */
    public function scheduleChanged(Reservation $reservation, bool $closed): void
    {
        $this->send($reservation->user, new EmailContent('Your barangay appointment needs a change', $this->hello($reservation->user),
            [$closed ? 'The barangay office will be closed on the day of your appointment.' : 'The session you booked is no longer available.',
                'Your request stays open. Please do not visit on that schedule. The office will contact you.'],
            $this->facts($reservation), action: 'Open my request', url: $this->requestUrl($reservation)));
    }

    /** Hindi inuulit ng email ang message; sinasabi lang kung saan ito babasahin. */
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
        // Puwedeng kulang ang user na hawak ng tumatawag (id at name lang), kaya binabasa ulit ang address at choices.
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
                // One reserved job per HTTP response even for a bulk operation. Cron handles
                // remaining jobs, retries and reminders. Never send directly alongside the queue.
                if (config('mail.work_after_response') && request()->route()) {
                    defer(fn () => Artisan::call('queue:work', [
                        'connection' => 'database', '--queue' => self::QUEUE,
                        '--once' => true, '--sleep' => 0, '--tries' => 3,
                    ]), 'resident-email-worker', always: true);
                }
            } catch (Throwable $exception) {
                // Naka-save na at nakikita na sa app ang action. Walang address o message text sa log.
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
