<?php

namespace App\Support;

/**
 * Laman ng isang branded email (views emails.branded at emails.branded-text). Bawal dito ang QR payload, buong address
 * o ID number.
 */
final class EmailContent
{
    /** Iisang sender name sa lahat ng email; ang address ay galing sa config('mail.from.address'). */
    public const FROM_NAME = 'SmartBarangay – Barangay Calayo';

    public const REASON_ACCOUNT = 'You received this email because you have a SmartBarangay account with Barangay Calayo.';

    /**
     * @param  list<string>  $lines  paragraphs before the details
     * @param  array<string, string>  $facts  label => value rows
     * @param  list<string>  $closing  paragraphs after the button
     * @param  bool  $optional  a reminder or office-message email the resident can turn off
     */
    public function __construct(
        public readonly string $subject,
        public readonly string $greeting,
        public readonly array $lines,
        public readonly array $facts = [],
        public readonly ?string $quote = null,
        public readonly ?string $action = null,
        public readonly ?string $url = null,
        public readonly array $closing = [],
        public readonly string $reason = self::REASON_ACCOUNT,
        public readonly bool $optional = false,
        public readonly ?string $secondAction = null,
        public readonly ?string $secondUrl = null,
    ) {}

    /** Link papunta sa email settings ng resident. */
    public static function preferencesUrl(): string
    {
        return route('resident.profile.edit').'#email-preferences';
    }

    /** Buong URL ng logo para sa email. */
    public static function logoUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/images/email-logo.png';
    }
}
