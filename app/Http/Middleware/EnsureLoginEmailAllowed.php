<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class EnsureLoginEmailAllowed
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('login.store', 'register.store')) {
            $this->ensureAllowed($request->input(Fortify::username()), Fortify::username());
        }

        if ($request->routeIs('two-factor.login.store') && $request->session()->has('login.id')) {
            $email = User::query()->whereKey($request->session()->get('login.id'))->value('email');
            $this->ensureAllowed($email, 'code');
        }

        return $next($request);
    }

    public static function allows(mixed $email): bool
    {
        if (! is_string($email) || trim($email) === '') {
            return false;
        }

        return Str::of(Config::string('fortify.login_allowed_emails'))
            ->lower()
            ->explode(',')
            ->map(fn (string $entry): string => trim($entry))
            ->containsStrict(Str::lower(trim($email)));
    }

    private function ensureAllowed(mixed $email, string $field): void
    {
        if (! self::allows($email)) {
            throw ValidationException::withMessages([$field => trans('auth.failed')]);
        }
    }
}
