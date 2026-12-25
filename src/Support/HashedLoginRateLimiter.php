<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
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
 * An attempt with an address that is looked up in two spellings counts under both, by {@see LoginThrottleKey::all()},
 * and is refused where one of the two counts is full.
 *
 * A successful sign-in leaves the count as it is, and it ends a minute after its first failed attempt.
 */
final class HashedLoginRateLimiter extends LoginRateLimiter
{
    /** The key Fortify's methods count under while {@see self::underEachKey()} calls one of them. */
    private ?string $key = null;

    /** @return mixed the highest count of the attempt, which Laravel leaves untyped */
    #[Override]
    public function attempts(Request $request): mixed
    {
        return max($this->underEachKey($request, parent::attempts(...)));
    }

    /** Whether one of the counts of the attempt is full. Fortify asks this before a sign-in looks for its account. */
    #[Override]
    public function tooManyAttempts(Request $request): bool
    {
        SignInSpelling::countedBy(self::class, $request, SignInSpelling::other($request->input(Fortify::username())));

        return in_array(true, $this->underEachKey($request, parent::tooManyAttempts(...)), true);
    }

    #[Override]
    public function increment(Request $request): void
    {
        $this->underEachKey($request, parent::increment(...));
    }

    /** The seconds until the last full count ends, and while none is full those of the count of the typed name. */
    #[Override]
    public function availableIn(Request $request): int
    {
        $counts = $this->underEachKey(
            $request,
            fn (Request $attempt): array => ['full' => parent::tooManyAttempts($attempt), 'seconds' => parent::availableIn($attempt)],
        );
        $full = array_filter($counts, static fn (array $count): bool => $count['full']);

        return $full === [] ? $counts[0]['seconds'] : max(array_column($full, 'seconds'));
    }

    /**
     * Fortify calls this after a successful sign-in, and the count stays all the same. It belongs to a name and not to
     * an account. Two accounts whose names differ in case alone share one, and so do two of the same name, such as
     * those of two tenants in one table. Cleared by the holder of the one, the count would leave them any number of
     * guesses at the password of the other.
     *
     * An application that lifts a limit itself clears the keys {@see LoginThrottleKey::all()} builds with Laravel's
     * `RateLimiter::clear()`.
     */
    #[Override]
    public function clear(Request $request): void {}

    #[Override]
    protected function throttleKey(Request $request): string
    {
        return $this->key ?? LoginThrottleKey::of($request);
    }

    /**
     * What a method of Fortify's limiter answers for each key an attempt counts under.
     *
     * @template TAnswer
     *
     * @param  Closure(Request): TAnswer  $method
     * @return non-empty-list<TAnswer>
     */
    private function underEachKey(Request $request, Closure $method): array
    {
        $answers = [];

        try {
            foreach (LoginThrottleKey::all($request) as $key) {
                $this->key = $key;
                $answers[] = $method($request);
            }
        } finally {
            $this->key = null;
        }

        return $answers;
    }
}
