<?php

namespace App\View\Composers;

use App\Enums\ResidencyStatus;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Actions for the error pages (resources/views/errors). It never runs a database query: the 500 and 503 pages must
 * render while the database is down. A user that the request already loaded gets "Go to dashboard"; a session
 * that is known to be signed in gets the sign-in route, which sends signed-in users on to their own dashboard.
 */
class ErrorPageComposer
{
    public function compose(View $view): void
    {
        $exception = $view->getData()['exception'] ?? null;

        $view->with([
            'errorHome' => $this->home(),
            // The one 403 with its own wording and action: a resident whose residency is not approved yet.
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

    /** Seconds from a Retry-After header (429 and maintenance), or null. */
    private function retryAfter(mixed $exception): ?int
    {
        $value = $exception instanceof HttpExceptionInterface ? ($exception->getHeaders()['Retry-After'] ?? null) : null;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
