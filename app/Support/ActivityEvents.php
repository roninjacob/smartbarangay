<?php

namespace App\Support;

use App\Enums\ActivityCategory;

/**
 * Lahat ng pangalan ng event ng Activity log sa iisang lugar: ang naka-save sa audit_logs at ang binabasa sa ibang
 * tables (request, payment, check-in, certificate, residency). English ang labels para sa page at CSV.
 */
final class ActivityEvents
{
    public const LOGIN_SUCCEEDED = 'login_succeeded';

    public const LOGOUT = 'logout';

    public const LOGIN_FAILED = 'login_failed';

    public const LOGIN_THROTTLED = 'login_throttled';

    public const PASSWORD_RESET_REQUESTED = 'password_reset_requested';

    public const PASSWORD_RESET_COMPLETED = 'password_reset_completed';

    public const PASSWORD_CHANGED = 'password_changed';

    public const EMAIL_VERIFIED = 'email_verified';

    public const SIGNED_OUT_IDLE = 'signed_out_idle';

    /** Galing sa SSH-only na admin commands; "System (SSH)" ang lumalabas na actor. */
    public const ADMIN_PASSWORD_RESET = 'admin_password_reset';

    public const ADMIN_ACTIVATED = 'admin_activated';

    public const ADMIN_DEACTIVATED = 'admin_deactivated';

    public const UNVERIFIED_CLEANUP = 'unverified_accounts_removed';

    public const CSV_EXPORTED = 'csv_exported';

    public const CERTIFICATE_DOWNLOADED = 'certificate_downloaded';

    public const CERTIFICATE_PRINTED = 'certificate_printed';

    public const CERTIFICATE_VOIDED = 'certificate_voided';

    /** Nagsabi ang resident ng ibang araw ng pagkuha; hindi nagbabago ang booked na session. */
    public const PICKUP_DAY_CHANGED = 'pickup_day_changed';

    /** Inayos ng office ang naka-save na details; nandito ang luma at bagong values. */
    public const DETAILS_CORRECTED = 'details_corrected';

    /** "Reprint without changes". */
    public const CERTIFICATE_REPLACED = 'certificate_replaced';

    /** Binago ng resident ang Pending na request. */
    public const REQUEST_EDITED = 'request_edited';

    public const PAYMENT_VOIDED = 'payment_voided';

    public const PAY_FIRST_CHANGED = 'pay_first_changed';

    public const OFFICE_HOURS_SYNCED = 'synced_office_hours_sessions';

    public const RESIDENCY_PROFILE_CHANGED = 'residency_profile_changed';

    public const RESIDENCY_RESUBMITTED = 'residency_resubmitted';

    /** Sino ang nag-message sa aling conversation; hindi sine-save ang laman ng message. */
    public const REQUEST_MESSAGE_SENT = 'request_message_sent';

    public const RESIDENCY_MESSAGE_SENT = 'residency_message_sent';

    /** Binabasa sa ibang tables; hindi sinusulat sa audit_logs. */
    public const REQUEST_SUBMITTED = 'request_submitted';

    public const STATUS_CHANGED = 'status_changed';

    public const REQUEST_REOPENED = 'request_reopened';

    public const QR_ISSUED = 'qr_issued';

    public const CHECKED_IN = 'checked_in';

    public const PAYMENT_RECORDED = 'payment_recorded';

    public const CERTIFICATE_GENERATED = 'certificate_generated';

    public const RESIDENCY_REVIEWED = 'residency_reviewed';

    /** Ang ConfigurationAudit ang nagsusulat ng "<created|updated|deleted>_<kind>". */
    public const SETTING_KINDS = [
        'service' => 'Service', 'schedule' => 'Schedule', 'requirement' => 'Requirement',
        'document_configuration' => 'Document layout', 'official_template' => 'Certificate template file',
        'sitio' => 'Sitio', 'schedule_closure' => 'Closed dates', 'schedule_open_day' => 'Extra open day',
        'office_hour' => 'Office hours', 'barangay_setting' => 'Barangay officials',
        'same_day_booking' => 'Same-day booking',
    ];

    public const SECURITY = [self::LOGIN_SUCCEEDED, self::LOGOUT, self::LOGIN_FAILED, self::LOGIN_THROTTLED,
        self::PASSWORD_RESET_REQUESTED, self::PASSWORD_RESET_COMPLETED, self::PASSWORD_CHANGED, self::EMAIL_VERIFIED,
        self::SIGNED_OUT_IDLE, ...self::CONSOLE];

    public const CONSOLE = [self::ADMIN_PASSWORD_RESET, self::ADMIN_ACTIVATED, self::ADMIN_DEACTIVATED];

    private const LABELS = [
        self::LOGIN_SUCCEEDED => 'Signed in', self::LOGOUT => 'Signed out', self::LOGIN_FAILED => 'Failed sign-in',
        self::LOGIN_THROTTLED => 'Sign-in blocked (too many attempts)', self::PASSWORD_RESET_REQUESTED => 'Password reset requested',
        self::PASSWORD_RESET_COMPLETED => 'Password reset completed', self::PASSWORD_CHANGED => 'Password changed', self::EMAIL_VERIFIED => 'Email verified',
        self::SIGNED_OUT_IDLE => 'Signed out after inactivity', self::ADMIN_PASSWORD_RESET => 'Admin password reset',
        self::ADMIN_ACTIVATED => 'Admin reactivated', self::ADMIN_DEACTIVATED => 'Admin deactivated',
        self::UNVERIFIED_CLEANUP => 'Unverified accounts removed',
        self::CSV_EXPORTED => 'CSV downloaded', self::CERTIFICATE_DOWNLOADED => 'Certificate downloaded',
        self::CERTIFICATE_PRINTED => 'Certificate printed', self::CERTIFICATE_VOIDED => 'Certificate voided',
        self::DETAILS_CORRECTED => 'Details corrected', self::CERTIFICATE_REPLACED => 'Certificate replaced',
        self::REQUEST_EDITED => 'Resident changed the request', self::PAYMENT_VOIDED => 'Payment voided',
        self::PICKUP_DAY_CHANGED => 'Pickup day changed', self::PAY_FIRST_CHANGED => 'Pay first before printing changed',
        self::OFFICE_HOURS_SYNCED => 'Office hours sessions updated', self::RESIDENCY_PROFILE_CHANGED => 'Resident changed profile details',
        self::REQUEST_SUBMITTED => 'Request submitted', self::STATUS_CHANGED => 'Status changed', self::REQUEST_REOPENED => 'Request reopened', self::QR_ISSUED => 'QR ticket issued',
        self::CHECKED_IN => 'Resident checked in', self::PAYMENT_RECORDED => 'Payment recorded',
        self::CERTIFICATE_GENERATED => 'Certificate generated', self::RESIDENCY_REVIEWED => 'Residency reviewed',
        self::RESIDENCY_RESUBMITTED => 'Residency resubmitted', self::REQUEST_MESSAGE_SENT => 'Request message sent',
        self::RESIDENCY_MESSAGE_SENT => 'Residency message sent',
    ];

    /** Kung saang grupo ng Activity log kasama ang event. */
    public static function category(string $event): ActivityCategory
    {
        return match (true) {
            in_array($event, self::SECURITY, true) => ActivityCategory::Security,
            $event === self::CSV_EXPORTED => ActivityCategory::Exports,
            in_array($event, [self::CERTIFICATE_DOWNLOADED, self::CERTIFICATE_GENERATED, self::CERTIFICATE_PRINTED, self::CERTIFICATE_VOIDED, self::CERTIFICATE_REPLACED], true) => ActivityCategory::Certificates,
            in_array($event, [self::REQUEST_SUBMITTED, self::STATUS_CHANGED, self::REQUEST_REOPENED, self::REQUEST_MESSAGE_SENT, self::PICKUP_DAY_CHANGED, self::DETAILS_CORRECTED, self::REQUEST_EDITED], true) => ActivityCategory::Requests,
            in_array($event, [self::QR_ISSUED, self::CHECKED_IN], true) => ActivityCategory::Pickup,
            in_array($event, [self::PAYMENT_RECORDED, self::PAYMENT_VOIDED], true) => ActivityCategory::Payments,
            in_array($event, [self::RESIDENCY_PROFILE_CHANGED, self::RESIDENCY_REVIEWED, self::RESIDENCY_RESUBMITTED, self::RESIDENCY_MESSAGE_SENT, self::PAY_FIRST_CHANGED], true),
            (bool) preg_match('/\A(created|updated|deleted)_resident_account\z/', $event) => ActivityCategory::Accounts,
            $event === self::OFFICE_HOURS_SYNCED, self::settingKind($event) !== null => ActivityCategory::Settings,
            default => ActivityCategory::System,
        };
    }

    /** English na label ng event para sa page at CSV. */
    public static function label(string $event): string
    {
        if (isset(self::LABELS[$event])) {
            return self::LABELS[$event];
        }
        if (preg_match('/\A(created|updated|deleted)_resident_account\z/', $event, $match)) {
            return 'Resident account '.$match[1];
        }
        if (($kind = self::settingKind($event)) !== null) {
            $operation = ['created' => 'added', 'updated' => 'changed', 'deleted' => 'removed'][strtok($event, '_')];

            return self::SETTING_KINDS[$kind].' '.$operation;
        }

        return ucfirst(str_replace('_', ' ', $event));
    }

    /** Kung anong setting ang event, halimbawa "service" para sa "updated_service"; null kapag hindi setting. */
    public static function settingKind(string $event): ?string
    {
        if (! preg_match('/\A(created|updated|deleted)_([a-z_]+)\z/', $event, $match)) {
            return null;
        }

        return array_key_exists($match[2], self::SETTING_KINDS) ? $match[2] : null;
    }

    /** Sign-in at password events, na may IP address at browser. */
    public static function isSecurity(string $event): bool
    {
        return in_array($event, self::SECURITY, true);
    }
}
