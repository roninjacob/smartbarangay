<?php

namespace App\View\Composers;

use App\Enums\ResidencyStatus;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Actions para sa error pages (resources/views/errors). Walang database query dito: dapat lumabas ang 500 at 503 kahit
 * down ang database. Ang user na naka-load na ay makakakita ng "Go to dashboard"; ang session na alam na naka-sign in
 * ay pupunta sa sign-in route, na magdadala sa sariling dashboard.
 */
class ErrorPageComposer
{
    /** Nilalagay sa error page ang tamang buttons at message. */
    public function compose(View $view): void
    {
        $exception = $view->getData()['exception'] ?? null;

        $view->with([
            'errorHome' => $this->home(),
            // Ang nag-iisang 403 na may sariling wording at action: resident na hindi pa approved ang residency.
            'residencyMessage' => $exception instanceof Throwable && $exception->getMessage() === ResidencyStatus::BLOCKED_MESSAGE
                ? ResidencyStatus::BLOCKED_MESSAGE : null,
            'retryAfter' => $this->retryAfter($exception),
        ]);
    }

    /** @return array{url: string, label: string, signed_in: bool} */
    private function home(): array
    {
        try {
            $guard = Auth::guard('web');
            $user = $guard->hasUser() ? $guard->user() : null;
            if ($user instanceof User && $user->is_active) {
                return ['url' => route($user->entryRouteName()), 'label' => 'Go to dashboard', 'signed_in' => true];
            }
            $session = request()->hasSession() ? request()->session() : null;
            if ($user === null && $session?->isStarted() && $session->has($guard->getName())) {
                return ['url' => route('login'), 'label' => 'Go to dashboard', 'signed_in' => true];
            }

            return ['url' => route('home'), 'label' => 'Go to home', 'signed_in' => false];
        } catch (Throwable) {
            return ['url' => url('/'), 'label' => 'Go to home', 'signed_in' => false];
        }
    }

    /** Segundo galing sa Retry-After header (429 at maintenance), o null. */
    private function retryAfter(mixed $exception): ?int
    {
        $value = $exception instanceof HttpExceptionInterface ? ($exception->getHeaders()['Retry-After'] ?? null) : null;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
