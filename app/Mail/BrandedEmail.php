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

/** Lahat ng email sa residents: iisang HTML layout, katugmang plain text, at iisang sender name. */
class BrandedEmail extends Mailable
{
    use Queueable, SerializesModels;

    public const VIEWS = ['emails.branded', 'emails.branded-text'];

    /** Kapag hindi naipadala, uulitin pagkalipas ng 1 at 10 minuto, tapos mapupunta sa failed_jobs. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly EmailContent $email) {}

    /** Subject at sender ng email. */
    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), EmailContent::FROM_NAME), subject: $this->email->subject);
    }

    /** HTML at plain text na view ng email. */
    public function content(): Content
    {
        return new Content(view: self::VIEWS[0], text: self::VIEWS[1]);
    }

    /** "Unsubscribe" ay lumalabas lang sa emails na talagang puwedeng i-off ng resident. */
    public function headers(): Headers
    {
        return new Headers(text: $this->email->optional ? ['List-Unsubscribe' => '<mailto:'.config('mail.from.address').'?subject=Unsubscribe>, <'.EmailContent::preferencesUrl().'>'] : []);
    }

    /** Parehong layout para sa verification at password reset emails ng Laravel. */
    public static function message(EmailContent $email): MailMessage
    {
        return (new MailMessage)->from(config('mail.from.address'), EmailContent::FROM_NAME)
            ->subject($email->subject)->action((string) $email->action, (string) $email->url)
            ->salutation('SmartBarangay · Barangay Calayo, Nasugbu, Batangas')
            ->view(self::VIEWS, ['email' => $email]);
    }
}
