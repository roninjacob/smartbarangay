<?php

namespace App\Support;

/**
 * What one branded email says (views emails.branded and emails.branded-text). Never put a QR payload, a full
 * address or an ID number in it.
 */
final class EmailContent
{
    /** The same sender name on every email; the address comes from config('mail.from.address'). */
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

    public static function preferencesUrl(): string
    {
        return route('resident.profile.edit').'#email-preferences';
    }

    public static function logoUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/images/email-logo.png';
    }
}
