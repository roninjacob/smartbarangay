<?php

namespace App\Enums;

use App\Services\AccountNotifications;
use App\Services\MessageNotifications;
use App\Services\PickupPlans;
use App\Services\ReservationNotifications;
use App\Services\ScheduleChangeNotices;
use App\Services\ScheduledNotifications;

/** Notification page tabs. Every stored notification type belongs to exactly one category. */
enum NotificationCategory: string
{
    case Reservations = 'reservations';
    case Accounts = 'accounts';
    case Messages = 'messages';
    case Followups = 'followups';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Reservations => 'Reservations',
            self::Accounts => 'Accounts',
            self::Messages => 'Messages',
            self::Followups => 'Follow-ups',
            self::System => 'System',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Reservations => 'document',
            self::Accounts => 'users',
            self::Messages => 'chat',
            self::Followups => 'history',
            self::System => 'dashboard',
        };
    }

    /** @return list<string> */
    public function types(): array
    {
        return match ($this) {
            self::Reservations => ['resident.request_submitted', 'resident.request_under_review', 'resident.request_approved',
                'resident.ready_for_pickup', 'resident.payment_recorded', 'resident.request_completed', 'resident.request_rejected',
                'resident.request_cancelled', ReservationNotifications::RESIDENT_CHECKED_IN, 'admin.new_reservation', 'admin.resident_cancelled',
                ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER, ScheduledNotifications::RESIDENT_PICKUP_REMINDER, ScheduleChangeNotices::TYPE,
                ReservationNotifications::RESIDENT_REOPENED, PickupPlans::DAY_CLOSED_TYPE, PickupPlans::DAY_SET_TYPE, PickupPlans::ADMIN_TYPE,
                ReservationNotifications::RESIDENT_RETURNED, ReservationNotifications::RESIDENT_CORRECTED, ReservationNotifications::RESIDENT_PAYMENT_VOIDED, ReservationNotifications::ADMIN_CORRECTED],
            self::Accounts => [...AccountNotifications::RESIDENT_TYPES, ...AccountNotifications::ADMIN_TYPES],
            self::Messages => MessageNotifications::TYPES,
            self::Followups => ['admin.cancellation_requested', 'resident.cancellation_review'],
            self::System => [ScheduledNotifications::ADMIN_DAILY_SUMMARY],
        };
    }

    public static function forType(string $type): ?self
    {
        foreach (self::cases() as $category) {
            if (in_array($type, $category->types(), true)) {
                return $category;
            }
        }

        return null;
    }
}
