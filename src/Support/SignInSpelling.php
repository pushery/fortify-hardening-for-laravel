<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * Hands the steps of Fortify's sign-in the address in the spelling its account holds it in.
 *
 * Fortify's steps, and a callback set through `Fortify::authenticateUsing()`, read the address off the request. So it
 * stands there in that spelling while a step runs, and as it was typed afterwards: a refused sign-in sends the form
 * back with what the request holds, and the other spelling would say that the address has an account.
 *
 * Only where the limiter in front of a sign-in has counted it under both spellings: the one `fortify.limiters.login`
 * names, which {@see SignInRouteLimiter} asks for each, or the package's where the key is not set. Each notes on the
 * request that it has. Without that note the second spelling would come with attempts of its own.
 *
 * @internal
 */
final readonly class SignInSpelling
{
    /** The request attribute that keeps the spelling the request holds while a step runs, so the next step asks nothing. */
    private const string REQUEST_ATTRIBUTE = 'fortify-hardening.sign_in_spelling';

    /** The request attribute, before the class of a limiter, that keeps the spelling it has counted beside the typed one. */
    private const string COUNTED_ATTRIBUTE = 'fortify-hardening.counted_spelling:';

    public function __construct(
        private HeldSpelling $spelling,
        private Accounts $accounts,
        private Settings $settings,
    ) {}

    /**
     * The other spelling of a typed address, or null where it is neither of two. It is null as well where
     * `fortify.username` names another field than `fortify.email`.
     *
     * @param  mixed  $typed  what a request holds for the username
     */
    public static function other(mixed $typed): ?string
    {
        // A username of its own names no inbox, so nothing says that two spellings of one are the same.
        return is_string($typed) && Container::getInstance()->make(Settings::class)->signsInWithTheAddress()
            ? EitherSpelling::of($typed)?->other
            : null;
    }

    /**
     * Notes that a limiter has counted an attempt under the other spelling as well, or with null that it has not.
     *
     * @param  class-string  $limiter
     */
    public static function countedBy(string $limiter, Request $request, ?string $other): void
    {
        $request->attributes->set(self::COUNTED_ATTRIBUTE.$limiter, $other);
    }

    /** @param  Closure(): void  $step */
    public function during(Request $request, Closure $step): void
    {
        $field = Fortify::username();
        $typed = $request->input($field);
        $other = self::other($typed);

        if (! is_string($typed) || $other === null || $request->attributes->get(self::REQUEST_ATTRIBUTE) === $typed || ! $this->isCountedUnder($request, $other)) {
            $step();

            return;
        }

        $held = $this->spelling->of($typed, $this->accounts->find(...));
        $request->merge([$field => $held]);
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $held);

        try {
            $step();
        } finally {
            $request->merge([$field => $typed]);
            $request->attributes->remove(self::REQUEST_ATTRIBUTE);
        }
    }

    /** Whether the limiter in front of the sign-in has counted the attempt under the other spelling as well. */
    private function isCountedUnder(Request $request, string $other): bool
    {
        $limiter = $this->settings->limitsTheSignInRoute() ? SignInRouteLimiter::class : HashedLoginRateLimiter::class;
        $counted = $request->attributes->get(self::COUNTED_ATTRIBUTE.$limiter);

        // Between the limiter and the sign-in Fortify writes the username in small letters, where an application says so.
        return is_string($counted) && Str::lower($counted) === Str::lower($other);
    }
}
