<?php

namespace App\Services;

use App\Models\BarangaySetting;
use App\Models\MessageThread;
use App\Models\OfficeHour;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use App\Support\AttentionItem;
use App\Support\SameDayBooking;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Listahan ng "Needs your attention" ni admin: iisang source para sa dashboard panel, sign-in popup, nav badges at
 * daily summary. Isang COUNT/EXISTS query bawat bilang gamit ang model scopes. Naka-save ang bilang sa kasalukuyang
 * request para hindi dalawang beses magbilang.
 */
class AdminAttention
{
    private const MEMO = 'admin_attention_counts';

    /** @return list<AttentionItem> Items with a count above zero, urgent first. */
    public function items(bool $fresh = false): array
    {
        if ($fresh) {
            request()->attributes->remove(self::MEMO);
        }
        $now = CarbonImmutable::now('Asia/Manila');
        $reservations = fn (array $filter) => route('admin.reservations.index', $filter);
        $residents = $this->count('residents_review');
        $changed = $residents > 0 ? $this->count('residents_changed') : 0;
        $resubmitted = $residents > 0 ? $this->count('residents_resubmitted') : 0;
        $review = $this->count('requests_review');
        $corrected = $review > 0 ? $this->count('requests_corrected') : 0;
        $setup = $this->count('setup_schedule');
        // Hinahanap lang kapag walang bukas, kaya walang dagdag na query sa normal na page load.
        $noHours = $setup > 0 && $this->count('office_hours_saved') === 0;

        return AttentionItem::visible([
            new AttentionItem('setup_schedule', $noHours ? 'Setup: set your office hours so residents can book' : 'Setup: no open schedule in the next 7 days', $setup, AttentionItem::URGENT,
                $noHours ? 'Choose your open days and session times once; sessions are then added automatically.' : 'Residents cannot book an appointment until you open a schedule with free slots.',
                route('admin.schedules.calendar').($noHours ? '#office-hours' : ''), 'Fix setup', 'calendar', showCount: false),
            new AttentionItem('setup_fee', 'Setup: active service without a fee', $this->count('setup_fee'), AttentionItem::URGENT,
                'Residents cannot request a service until its fee is set (use ₱0.00 for a free service).', route('admin.services.index', ['setup' => 'fee_missing']), 'Fix setup', 'services'),
            new AttentionItem('setup_sitio', 'Setup: no active sitio', $this->count('setup_sitio'), AttentionItem::URGENT,
                'Residents cannot choose a sitio for their address.', route('admin.sitios.index'), 'Fix setup', 'globe', showCount: false),
            new AttentionItem('payment_check', 'Payment needs checking', $this->count('payment_check'), AttentionItem::URGENT,
                'The recorded payment does not match the request\'s fee.', $reservations(['followup' => 'payment_check']), 'Review', 'cash'),
            new AttentionItem('schedule_action', 'Bookings to handle on closed days', $this->count('schedule_action'), AttentionItem::ACTION,
                'The office is closed that day (or the session is off), but these requests were not cancelled. Contact these residents.', route('admin.schedules.calendar'), 'Open calendar', 'calendar'),
            new AttentionItem('messages', 'Messages from residents', $this->count('messages'), AttentionItem::ACTION,
                'Conversations that are unread or waiting for an office reply.', route('admin.messages.index'), 'Open messages', 'chat'),
            new AttentionItem('residents_resubmitted', 'Resubmitted after corrections', $resubmitted, AttentionItem::ACTION,
                'Residents who corrected their profile or asked for another review. Compare what changed and decide.', route('admin.users.index', ['review' => 'resubmitted']), 'Review', 'refresh'),
            new AttentionItem('residents_review', 'Residents waiting for residency review', $residents - $resubmitted, AttentionItem::ACTION,
                self::residentReason($residents - $changed - $resubmitted, $changed), route('admin.users.index', ['review' => 'waiting']), 'Review', 'users'),
            new AttentionItem('requests_review', 'Requests waiting for review', $review, AttentionItem::ACTION,
                'Pending and Under Review requests.'.($corrected > 0 ? ' '.$corrected.' '.($corrected === 1 ? 'was' : 'were').' corrected by the resident.' : ''), $reservations(['followup' => 'awaiting_review']), 'Open list', 'document'),
            new AttentionItem('past_not_reviewed', 'Past appointment, not reviewed', $this->count('past_not_reviewed'), AttentionItem::ACTION,
                'The appointment has passed but the request is still Pending or Under Review.', $reservations(['followup' => 'past_not_reviewed']), 'Open list', 'history'),
            new AttentionItem('past_not_ready', 'Past appointment, not ready', $this->count('past_not_ready'), AttentionItem::ACTION,
                'The appointment has passed but the document is not Ready for Pickup. Prepare it or contact the resident.', $reservations(['followup' => 'past_not_ready']), 'Open list', 'history'),
            new AttentionItem('not_collected', 'Documents not collected', $this->count('not_collected'), AttentionItem::ACTION,
                'Ready for Pickup, the appointment has ended and no check-in is recorded.', $reservations(['followup' => 'past_appointment']), 'Open list', 'services'),
            new AttentionItem('pickup_unfinished', 'Pickup not finished', $this->count('pickup_unfinished'), AttentionItem::ACTION,
                'The resident checked in, but payment, printing or completion is still open.', $reservations(['followup' => 'pickup_unfinished']), 'Open list', 'check'),
            new AttentionItem('print', 'Print today', $this->count('print', $now), AttentionItem::ACTION,
                'Certificates for residents who will come today and are not printed yet.', route('admin.print-queue.index'), 'Open print list', 'print'),
            new AttentionItem('cancellations', 'Cancellation requests', $this->count('cancellations'), AttentionItem::ACTION,
                'Residents asked to cancel. Review each request.', $reservations(['followup' => 'cancellation']), 'Review', 'status'),
            new AttentionItem('rejected_residents', 'Active requests of rejected residents', $this->count('rejected_residents'), AttentionItem::ACTION,
                'These requests stay open. Review each one before you release anything.', $reservations(['followup' => 'rejected_resident']), 'Open list', 'x-circle'),
            new AttentionItem('deactivated_residents', 'Active requests of deactivated residents', $this->count('deactivated_residents'), AttentionItem::ACTION,
                'The resident cannot sign in and their QR ticket is denied.', $reservations(['followup' => 'deactivated_resident']), 'Open list', 'ban'),
            new AttentionItem('today', 'Appointments today', $this->count('today', $now), AttentionItem::INFO,
                'Active requests with an appointment today, Philippine time.', $reservations(['followup' => 'today']), 'Open list', 'calendar'),
        ]);
    }

    /** Requests na naghihintay ng review (badge ng Reservations). */
    public function requestsToReview(): int
    {
        return $this->count('requests_review');
    }

    /** Residents na naghihintay ng residency review (badge ng Residents & Users). */
    public function residentsToReview(): int
    {
        return $this->count('residents_review');
    }

    /** Conversations na unread o naghihintay ng sagot ng office (badge ng Messages). */
    public function messagesToAnswer(): int
    {
        return $this->count('messages');
    }

    /** Text ng attention item ng residents (bago at nagbago ang profile). */
    public static function residentReason(int $new, int $changed): string
    {
        return implode(' · ', array_filter([
            $new > 0 ? $new.' new '.($new === 1 ? 'account' : 'accounts') : null,
            $changed > 0 ? $changed.' changed '.($changed === 1 ? 'profile' : 'profiles') : null,
        ])) ?: 'Waiting for your residency review.';
    }

    /** Query: may slot na puwedeng i-book sa susunod na 7 araw. Hindi kasama ang slots sa saradong petsa. */
    private function hasOpenSlot(CarbonImmutable $now): bool
    {
        $until = $now->addDays(7);
        $closed = array_keys(app(ScheduleAvailability::class)->closedDates($now, $until));
        $open = fn (SameDayBooking $booking, CarbonImmutable $from): bool => Schedule::openForBooking($booking, $from, $until)->excludingDates($closed)->exists();

        // Mula sa dulo ng araw na ito, susunod na araw na lang ang binibilang at hindi na kailangan ng same-day
        // setting.
        return $open(new SameDayBooking, $now->endOfDay()) || $open(BarangaySetting::sameDayBooking(), $now);
    }

    private function count(string $key, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('Asia/Manila');

        return $this->memo($key, fn (): int => match ($key) {
            'setup_schedule' => $this->hasOpenSlot($now) ? 0 : 1,
            'office_hours_saved' => OfficeHour::query()->exists() ? 1 : 0,
            'setup_fee' => Service::active()->missingFee()->count(),
            'setup_sitio' => Sitio::active()->exists() ? 0 : 1,
            'payment_check' => Reservation::paymentNeedsChecking()->count(),
            'schedule_action' => app(ScheduleCalendar::class)->needsActionCount($now),
            'residents_review' => User::awaitingResidencyReview()->count(),
            'residents_changed' => User::awaitingResidencyReview('changed')->count(),
            'residents_resubmitted' => User::awaitingResidencyReview('resubmitted')->count(),
            'messages' => MessageThread::needsOffice()->count(),
            'rejected_residents' => Reservation::ofRejectedResidents()->count(),
            'deactivated_residents' => Reservation::ofDeactivatedResidents()->count(),
            'requests_review' => Reservation::awaitingReview()->count(),
            'requests_corrected' => Reservation::correctedByResident()->count(),
            'past_not_reviewed' => Reservation::pastNotReviewed($now)->count(),
            'past_not_ready' => Reservation::pastNotReady($now)->count(),
            'not_collected' => Reservation::pastAppointmentWithoutArrival($now)->count(),
            'pickup_unfinished' => Reservation::pickupNotFinished()->count(),
            'print' => app(PrintQueue::class)->waiting($now),
            'cancellations' => Reservation::withPendingCancellation()->count(),
            'today' => Reservation::appointmentsOn($now)->count(),
        });
    }

    private function memo(string $key, Closure $count): int
    {
        $counts = request()->attributes->get(self::MEMO, []);
        if (! array_key_exists($key, $counts)) {
            $counts[$key] = $count();
            request()->attributes->set(self::MEMO, $counts);
        }

        return $counts[$key];
    }
}
