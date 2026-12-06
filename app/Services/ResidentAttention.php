<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Models\User;
use App\Support\AttentionItem;
use Carbon\CarbonImmutable;

/** The resident dashboard "Needs your attention" list. Only items that apply right now are returned. */
class ResidentAttention
{
    public const SITIO_TEXT = 'Choose your sitio in your profile so your address is complete.';

    /** @return list<AttentionItem> */
    public function items(User $resident): array
    {
        $now = CarbonImmutable::now('Asia/Manila');
        $ready = $resident->reservations()->withStatus(ReservationStatus::ReadyForPickup->value)->count();
        $next = $resident->reservations()->nextAppointment($now)->with('service:id,name')->first();
        $review = $resident->residency_status === ResidencyStatus::NeedsCorrection ? $resident->latestResidencyReview() : null;

        return AttentionItem::visible([
            new AttentionItem('ready', 'Your document is ready — visit the barangay hall', $ready, AttentionItem::ACTION,
                'Bring your QR ticket to the Barangay Calayo hall to pay any fee and get your document.',
                route('resident.qr-tickets.index'), 'Open QR tickets', 'qr', showCount: $ready > 1),
            new AttentionItem('correction', ResidencyStatus::NeedsCorrection->label(), (int) ($resident->residency_status === ResidencyStatus::NeedsCorrection), AttentionItem::ACTION,
                $review?->resident_message ?: 'Open your profile to see what the office asked you to correct.',
                route('resident.profile.edit'), 'Update profile', 'account', showCount: false),
            new AttentionItem('sitio', 'Choose your sitio', (int) $resident->needsSitio(), AttentionItem::ACTION,
                self::SITIO_TEXT, route('resident.profile.edit').'#personal-heading', 'Open profile', 'globe', showCount: false),
            new AttentionItem('residency_pending', ResidencyStatus::Pending->label(), (int) ($resident->residency_status === ResidencyStatus::Pending), AttentionItem::INFO,
                'The barangay office will review your residency. You can update your profile and track your requests.',
                route('resident.profile.edit'), 'View profile', 'users', showCount: false),
            new AttentionItem('upcoming', $next ? 'Upcoming appointment: '.$next->appointment_starts_at->format('M j, Y').', '
                .($next->appointment_session ? $next->appointment_time_range : $next->appointment_starts_at->format('g:i A')) : 'Upcoming appointment', (int) ($next !== null), AttentionItem::INFO,
                $next ? $next->service->name.' request #'.$next->id.'. Philippine time.' : '',
                $next ? route('resident.reservations.show', $next) : route('resident.reservations.index'), 'View request', 'calendar', showCount: false),
        ]);
    }
}
