<?php

namespace App\Providers;

use App\Mail\BrandedEmail;
use App\Services\IdleSession;
use App\Services\MessageThreads;
use App\Support\DayPart;
use App\Support\EmailContent;
use App\View\Composers\AttentionComposer;
use App\View\Composers\ErrorPageComposer;
use App\View\Composers\ReservationFollowupsComposer;
use App\View\Composers\ResidentAccountComposer;
use App\View\Presenters\NotificationFeedPresenter;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Main service provider ng app. */
class AppServiceProvider extends ServiceProvider
{
    /** Dito sine-setup ang rate limits, password rule, view composers at iba pang settings pagka-start ng app. */
    public function boot(): void
    {
        // Status: bawat 5 s kapag idle, bawat 1.5 s habang may result, 1 s kapag retry. Preview: isang upload bawat 0.8
        // s habang tinitingnan ni admin ang camera.
        foreach (['status' => 60, 'preview' => 90] as $action => $limit) {
            RateLimiter::for('iot-'.$action.'-ip', fn (Request $request) => Limit::perMinute($limit * 2)
                ->by('iot-'.$action.'-ip:'.hash('sha256', (string) $request->server('REMOTE_ADDR'))));
            RateLimiter::for('iot-'.$action.'-device', fn (Request $request) => Limit::perMinute($limit)
                ->by('iot-'.$action.'-device:'.$request->attributes->get('iot_device_id')));
        }
        RateLimiter::for('iot-ip', fn (Request $request) => Limit::perMinute(config('iot.ip_requests_per_minute'))
            ->by('iot-ip:'.hash('sha256', (string) $request->server('REMOTE_ADDR'))));
        RateLimiter::for('iot-device', fn (Request $request) => Limit::perMinute(config('iot.device_requests_per_minute'))
            ->by('iot-device:'.$request->attributes->get('iot_device_id')));
        View::composer('layouts.app', fn ($view) => $view->with('dayPart', DayPart::current()));
        View::composer('partials.notification-bell', function ($view) {
            $user = auth()->user();
            $feed = new NotificationFeedPresenter($user->role);
            $view->with('notificationUnreadCount', $user->unreadNotifications()->count())->with('notificationFeed', $feed)
                ->with('notificationMenu', $feed->items($user->notificationHistory()->limit(NotificationFeedPresenter::MENU_LIMIT)->get()));
        });
        View::composer('partials.idle-dialog', function ($view) {
            $idle = app(IdleSession::class);
            $view->with(['idleSecondsLeft' => $idle->timeout(), 'idleWarningSeconds' => $idle->warning()]);
        });
        View::composer('reservations.followups', ReservationFollowupsComposer::class);
        View::composer('errors::*', ErrorPageComposer::class);
        View::composer('components.app-navigation', AttentionComposer::class.'@navigation');
        View::composer('partials.admin-attention-popup', AttentionComposer::class.'@popup');
        View::composer('partials.resident-notices', function ($view) {
            $user = auth()->user();
            $view->with('importantNotices', (new NotificationFeedPresenter($user->role))->items($user->unacknowledgedNotices()->limit(NotificationFeedPresenter::MENU_LIMIT)->get()));
        });
        View::composer('partials.residency-status', ResidentAccountComposer::class.'@residencyStatus');
        View::composer('partials.sitio-missing-note', ResidentAccountComposer::class.'@sitioNote');
        View::composer('partials.resident-identity-fields', ResidentAccountComposer::class.'@identityFields');
        RateLimiter::for('verification-email', fn (Request $request) => Limit::perMinute(1)->by('verification:'.$request->user()->id));
        RateLimiter::for('verification-status', fn (Request $request) => Limit::perMinute(12)->by('verification-status:'.$request->user()->id));
        RateLimiter::for('session-activity', fn (Request $request) => Limit::perMinute(60)->by('session-activity:'.$request->user()->id));
        // Ang bukas na conversation ay humihingi ng bagong messages bawat 30 segundo, sa bawat tab.
        RateLimiter::for('message-updates', fn (Request $request) => Limit::perMinute(60)->by('message-updates:'.$request->user()->id));
        // Para sa lahat ng conversation; may sariling limit din ang bawat isa (MessageThreads).
        RateLimiter::for('message-send', fn (Request $request) => Limit::perMinute(30)->by('message-send:'.$request->user()->id)
            ->response(fn (Request $request, array $headers) => throw ValidationException::withMessages(['body' => MessageThreads::waitMessage((int) ($headers['Retry-After'] ?? 60))])));
        // Iisang password rule para sa register, reset at change password.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)->by('password-change:'.$request->user()->id));
        RateLimiter::for('search-suggest', fn (Request $request) => Limit::perMinute(60)->by('search-suggest:'.$request->user()->id));
        RateLimiter::for('residency-review', fn (Request $request) => Limit::perMinute(20)->by('residency-review:'.$request->user()->id));
        RateLimiter::for('password-email', fn (Request $request) => [
            Limit::perMinute(5)->by('password-ip:'.$request->ip()),
            Limit::perMinute(1)->by('password-address:'.hash('sha256',
                strtolower(trim(is_string($request->input('email')) ? $request->input('email') : '')).'|'.$request->ip())),
        ]);

        VerifyEmail::toMailUsing(fn ($user, string $url) => BrandedEmail::message(new EmailContent('Verify your SmartBarangay email address', 'Hello '.$user->name.',',
            ['Welcome to SmartBarangay for Barangay Calayo, Nasugbu, Batangas.', 'Verify your email address to access your SmartBarangay account.'],
            action: 'Verify Email Address', url: $url,
            closing: ['This secure link expires in 60 minutes. If you did not create this account, no action is required.'],
            reason: 'You received this email because this address was used to create a SmartBarangay account.')));
        ResetPassword::toMailUsing(fn ($user, string $token) => BrandedEmail::message(new EmailContent('Reset your SmartBarangay password', 'Hello '.$user->name.',',
            ['We received a password reset request for your SmartBarangay account.'],
            action: 'Reset Password', url: route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]),
            closing: ['This secure link expires in '.config('auth.passwords.users.expire').' minutes.', 'If you did not request this change, you can safely ignore this email.'],
            reason: 'You received this email because a password reset was requested for this address.')));
    }
}
