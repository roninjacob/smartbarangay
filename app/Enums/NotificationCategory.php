<?php

namespace App\Enums;

use App\Services\AccountNotifications;
use App\Services\ScheduleChangeNotices;
use App\Services\ScheduledNotifications;

/** Notification page tabs. Every stored notification type belongs to exactly one category. */
enum NotificationCategory: string
{
    case Reservations = 'reservations';
    case Accounts = 'accounts';
    case Followups = 'followups';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Reservations => 'Reservations',
            self::Accounts => 'Accounts',
            self::Followups => 'Follow-ups',
            self::System => 'System',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Reservations => 'document',
            self::Accounts => 'users',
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
                'resident.request_cancelled', 'admin.new_reservation', 'admin.resident_cancelled',
                ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER, ScheduledNotifications::RESIDENT_PICKUP_REMINDER, ScheduleChangeNotices::TYPE],
            self::Accounts => [...AccountNotifications::RESIDENT_TYPES, ...AccountNotifications::ADMIN_TYPES],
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
