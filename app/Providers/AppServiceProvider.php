<?php

namespace App\Providers;

use App\Services\IdleSession;
use App\Support\DayPart;
use App\View\Composers\AttentionComposer;
use App\View\Composers\ErrorPageComposer;
use App\View\Composers\ReservationFollowupsComposer;
use App\View\Composers\ResidentAccountComposer;
use App\View\Presenters\NotificationFeedPresenter;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Status: every 5 s idle, every 1.5 s while a verification result is shown, 1 s retries.
        // Preview: one upload about every 0.8 s while an Admin views the camera.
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
        View::composer('partials.residency-status', ResidentAccountComposer::class.'@residencyStatus');
        View::composer('partials.sitio-missing-note', ResidentAccountComposer::class.'@sitioNote');
        View::composer('partials.resident-identity-fields', ResidentAccountComposer::class.'@identityFields');
        RateLimiter::for('verification-email', fn (Request $request) => Limit::perMinute(1)->by('verification:'.$request->user()->id));
        RateLimiter::for('verification-status', fn (Request $request) => Limit::perMinute(12)->by('verification-status:'.$request->user()->id));
        RateLimiter::for('session-activity', fn (Request $request) => Limit::perMinute(60)->by('session-activity:'.$request->user()->id));
        // One password rule for registration, reset and change password.
        Password::defaults(fn () => Password::min(8)->letters()->numbers());
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)->by('password-change:'.$request->user()->id));
        RateLimiter::for('search-suggest', fn (Request $request) => Limit::perMinute(60)->by('search-suggest:'.$request->user()->id));
        RateLimiter::for('residency-review', fn (Request $request) => Limit::perMinute(20)->by('residency-review:'.$request->user()->id));
        RateLimiter::for('password-email', fn (Request $request) => [
            Limit::perMinute(5)->by('password-ip:'.$request->ip()),
            Limit::perMinute(1)->by('password-address:'.hash('sha256',
                strtolower(trim(is_string($request->input('email')) ? $request->input('email') : '')).'|'.$request->ip())),
        ]);

        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Verify your SmartBarangay email address')
            ->greeting('Hello '.$user->name.',')
            ->line('Welcome to SmartBarangay for Barangay Calayo, Nasugbu, Batangas.')
            ->line('Verify your email address to access your SmartBarangay account.')
            ->action('Verify Email Address', $url)
            ->line('This secure link expires in 60 minutes. If you did not create this account, no action is required.')
            ->salutation('SmartBarangay · Barangay Calayo, Nasugbu, Batangas'));
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject('Reset your SmartBarangay password')
            ->greeting('Hello '.$user->name.',')
            ->line('We received a password reset request for your SmartBarangay account.')
            ->action('Reset Password', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
            ->line('This secure link expires in '.config('auth.passwords.users.expire').' minutes.')
            ->line('If you did not request this change, you can safely ignore this email.')
            ->salutation('SmartBarangay · Barangay Calayo, Nasugbu, Batangas'));
    }
}
