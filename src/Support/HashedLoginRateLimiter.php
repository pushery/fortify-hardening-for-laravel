<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter;
use Override;

/**
 * Fortify's sign-in limiter, counting under a key that names nobody and an IPv6 client by its network.
 *
 * Fortify counts failed sign-ins under the lower-cased address and the client IP as they are, from
 * release 1.45.0 on under the identifier of the account the address belongs to where there is one, so
 * every failed attempt writes the IP and often the address into the cache key, and a successful one
 * clears that key again. The key then stands in Redis or the cache table, and an error tracker records
 * it with every cache call it traces. Counted by the full IP, a host that holds an IPv6 network also
 * starts a count of its own from each address in it. This limiter counts under the key
 * {@see LoginThrottleKey::of()} builds: the name as the database compares it and the client, an IPv6 client
 * by its /64, hashed with the application key. The limit and the wait are Fortify's, and the key no longer
 * says who tried to sign in from where.
 *
 * A successful sign-in leaves the count as it is, and it ends a minute after its first failed attempt.
 */
final class HashedLoginRateLimiter extends LoginRateLimiter
{
    /**
     * Fortify calls this after a successful sign-in, and the count stays all the same. It belongs to a name and not to
     * an account. Two accounts whose names differ in case alone share one, and so do two of the same name, such as
     * those of two tenants in one table. Cleared by the holder of the one, the count would leave them any number of
     * guesses at the password of the other.
     *
     * An application that lifts a limit itself clears the key {@see LoginThrottleKey::of()} builds with Laravel's
     * `RateLimiter::clear()`.
     */
    #[Override]
    public function clear(Request $request): void {}

    #[Override]
    protected function throttleKey(Request $request): string
    {
        return LoginThrottleKey::of($request);
    }
}
