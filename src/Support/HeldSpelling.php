<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Support\Timebox;

/**
 * The spelling to look an account up by, where the domain of the typed address can be written in two ways.
 *
 * It is the one that was typed, unless an account holds the address in the other one, or the database refuses to look
 * for the typed one. The answer says whether an address has an account, so it goes to the lookup and into no response.
 *
 * @internal
 */
final readonly class HeldSpelling
{
    /** What the two lookups are held to, in microseconds, so their time does not tell whether one found an account. */
    private const int LOOKUPS_MICROSECONDS = 50_000;

    public function __construct(
        private Accounts $accounts,
        private Settings $settings,
    ) {}

    /**
     * Both lookups run for every address {@see EitherSpelling::of()} gives two spellings for, with an account or
     * without, and are held to a duration of their own: the minimum of a failed sign-in or reset begins where Laravel
     * looks the account up, which is after them.
     *
     * @param  Closure(string): ?object  $find  the account an address finds
     */
    public function of(string $typed, Closure $find): string
    {
        $address = EitherSpelling::of($typed);

        if (! $address instanceof EitherSpelling) {
            return $typed;
        }

        return new Timebox()->call(function () use ($address, $find, $typed): string {
            $asTyped = $this->accounts->unlessRefused(static fn (): ?object => $find($typed), refused: false);
            $otherwise = $this->accounts->unlessRefused(static fn (): ?object => $find($address->other));

            // No account holds letters the database refuses, and the next lookup of them would end in an error page. So
            // every such address goes on in the other spelling, with an account or without.
            if ($asTyped === false) {
                return $address->other;
            }

            return ! $address->isHeldBy($asTyped) && $address->isHeldBy($otherwise) ? $address->other : $typed;
        }, min(self::LOOKUPS_MICROSECONDS, $this->settings->guardTimeboxMicroseconds()));
    }
}
