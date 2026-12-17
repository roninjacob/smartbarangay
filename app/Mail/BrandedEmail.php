<?php

namespace App\Mail;

use App\Support\EmailContent;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\SerializesModels;

/** Every email to residents: one HTML layout, one matching plain-text part, one sender name. */
class BrandedEmail extends Mailable
{
    use Queueable, SerializesModels;

    public const VIEWS = ['emails.branded', 'emails.branded-text'];

    /** A failed delivery is tried again after 1 and 10 minutes, then kept in failed_jobs. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly EmailContent $email) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), EmailContent::FROM_NAME), subject: $this->email->subject);
    }

    public function content(): Content
    {
        return new Content(view: self::VIEWS[0], text: self::VIEWS[1]);
    }

    /** Mail apps show "Unsubscribe" only for the emails a resident can really turn off. */
    public function headers(): Headers
    {
        return new Headers(text: $this->email->optional ? ['List-Unsubscribe' => '<mailto:'.config('mail.from.address').'?subject=Unsubscribe>, <'.EmailContent::preferencesUrl().'>'] : []);
    }

    /** The same layout for Laravel's own verification and password reset notifications. */
    public static function message(EmailContent $email): MailMessage
    {
        return (new MailMessage)->from(config('mail.from.address'), EmailContent::FROM_NAME)
            ->subject($email->subject)->action((string) $email->action, (string) $email->url)
            ->salutation('SmartBarangay · Barangay Calayo, Nasugbu, Batangas')
            ->view(self::VIEWS, ['email' => $email]);
    }
}
