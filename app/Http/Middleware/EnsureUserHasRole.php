<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chine-check kung tama ang role (Admin o Resident) para sa route. */
class EnsureUserHasRole
{
    /** 403 kapag mali ang role. */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless($request->user()?->role === UserRole::from($role), 403);

        return $next($request);
    }
}
