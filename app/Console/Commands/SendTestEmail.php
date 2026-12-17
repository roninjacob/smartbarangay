<?php

namespace App\Console\Commands;

use App\Mail\BrandedEmail;
use App\Support\EmailContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/** Sends one sample of the branded email right away, to check delivery (inbox, spam folder, mail-tester.com). */
class SendTestEmail extends Command
{
    protected $signature = 'smartbarangay:mail-test {email : Address that receives the sample}';

    protected $description = 'Send one sample SmartBarangay email and show the mailer and From address in use';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }
        $this->line('Mailer: '.config('mail.default'));
        $this->line('From: '.EmailContent::FROM_NAME.' <'.config('mail.from.address').'>');
        try {
            Mail::to($email)->sendNow(new BrandedEmail(new EmailContent('SmartBarangay test email', 'Hello,',
                ['This is a test of the emails that residents receive from SmartBarangay.'],
                ['Sent' => now('Asia/Manila')->format('F j, Y, g:i A').' (Philippine time)'],
                action: 'Open SmartBarangay', url: url('/'),
                reason: 'You received this email because an administrator tested the email settings of SmartBarangay.')));
        } catch (Throwable $exception) {
            // The mail server's own answer can repeat account details, so only the kind of error is shown.
            $this->error('The email was not sent ('.class_basename($exception).'). Check the mail settings and the app password.');

            return self::FAILURE;
        }
        $this->info('Sent. Check the inbox and the spam folder of '.$email.'.');

        return self::SUCCESS;
    }
}
