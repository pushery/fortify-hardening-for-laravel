<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Laravel\Fortify\Fortify;
use Stringable;
use Throwable;

/**
 * The rate limiter an application puts on the sign-in route, asked for each spelling a sign-in looks an account up by.
 *
 * `fortify.limiters.login` names it, and it builds its keys from the address as it was typed. {@see SignInSpelling}
 * looks for the account by the other spelling of the domain as well, so an attempt counts under the limits of both.
 * What the limiter counts by, and how many attempts it grants, stays the application's.
 *
 * An attempt that cannot count under both keeps the limits of the typed spelling, and its sign-in looks for no other.
 *
 * @internal
 */
final readonly class SignInRouteLimiter
{
    /** @param  Closure(Request): mixed  $limiter  the one of the application */
    private function __construct(private Closure $limiter) {}

    /** Has the limiter of the sign-in route asked for each spelling, where one is registered under its name. */
    public static function askForEachSpelling(RateLimiter $limiters, Settings $settings): void
    {
        $name = $settings->signInLimiter();
        $limiter = $name === null ? null : $limiters->limiter($name);

        if ($name !== null && $limiter instanceof Closure) {
            $limiters->for($name, new self($limiter)->limits(...));
        }
    }

    /**
     * What the limiter answers for the typed address, with the limits it has for the other spelling alone behind it. A
     * limit that counts by something else, such as the IP, is the same for both and counts an attempt once.
     *
     * @return mixed a limit, several or a response, which Laravel leaves untyped
     */
    private function limits(Request $request): mixed
    {
        $answer = ($this->limiter)($request);
        $other = SignInSpelling::other($request->input(Fortify::username()));
        $limits = $other === null ? null : $this->limitsIn($answer);

        if ($other === null || $limits === null) {
            return $answer;
        }

        $added = $this->added($limits, $this->limitsFor($request, $other));
        SignInSpelling::countedBy(self::class, $request, $added === null ? null : $other);

        return [...$limits, ...$added ?? []];
    }

    /**
     * The limits the limiter sets for a spelling nobody typed, or null where it answers for it with anything else.
     *
     * @return list<Limit>|null
     */
    private function limitsFor(Request $request, string $spelling): ?array
    {
        $field = Fortify::username();
        $typed = $request->input($field);
        $request->merge([$field => $spelling]);

        try {
            return $this->limitsIn(($this->limiter)($request));
        } catch (Throwable) {
            // The limiter has answered for what was typed. An error over the other spelling, such as that of a column that
            // cannot write its letters, is no reason to end the request.
            return null;
        } finally {
            $request->merge([$field => $typed]);
        }
    }

    /**
     * The limits in an answer of the limiter, as they are now, or null where it holds anything else, such as a response.
     *
     * @param  mixed  $answer  what a limiter answers, which Laravel leaves untyped
     * @return list<Limit>|null
     */
    private function limitsIn(mixed $answer): ?array
    {
        $limits = [];

        // Laravel counts nothing for an answer that sets no limit, and does count one that stands in a list.
        foreach ($answer instanceof Unlimited ? [] : Collection::wrap($answer) as $limit) {
            if (! $limit instanceof Limit) {
                return null;
            }

            // A limiter can hand out one object each time and write the key of the request into it.
            $limits[] = clone $limit;
        }

        return $limits;
    }

    /**
     * The limits the other spelling adds to those of the typed one, or null where an attempt cannot count under both. So it
     * is where the limiter answers for the other one with anything but limits, and where it grants that one something else
     * under the same key: one count cannot hold two limits.
     *
     * @param  list<Limit>  $limits
     * @param  list<Limit>|null  $others
     * @return list<Limit>|null
     */
    private function added(array $limits, ?array $others): ?array
    {
        if ($others === null) {
            return null;
        }

        $granted = [];

        foreach ($limits as $limit) {
            $granted[$this->key($limit)] = [$limit->maxAttempts, $limit->decaySeconds];
        }

        $added = [];

        foreach ($others as $limit) {
            $shared = $granted[$this->key($limit)] ?? null;

            if ($shared === null) {
                $added[] = $limit;
            } elseif ($shared !== [$limit->maxAttempts, $limit->decaySeconds]) {
                return null;
            }
        }

        return $added;
    }

    /** The key of a limit as a text, the way Laravel writes it behind the name of the limiter. */
    private function key(Limit $limit): string
    {
        $key = $limit->key;

        return is_scalar($key) || $key instanceof Stringable ? (string) $key : '';
    }
}
