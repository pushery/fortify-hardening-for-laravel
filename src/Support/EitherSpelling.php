<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Support\Str;
use Pushery\FortifyHardening\Rules\PlainAddress;

/**
 * An address whose domain can be written in two ways that name the same inbox: in its own letters, as in
 * `ada@exámple.com`, and in the ASCII form the mailer sends to, as in `ada@xn--exmple-qta.com`.
 *
 * Which of the two reaches a form is up to the browser. Chrome and Edge turn what is typed into a field for an address
 * into the ASCII form as they send it, and Firefox sends it as it was typed.
 *
 * @internal
 */
final readonly class EitherSpelling
{
    private function __construct(
        /** The address in ASCII. */
        public string $ascii,
        /** The one of the two that was not typed. */
        public string $other,
    ) {}

    /**
     * The two spellings of a typed address, or null where it is neither of two.
     *
     * An address in a third spelling of the domain, with full-width letters or an accent behind its letter for one, is
     * no spelling here. An address has any number of those, and each would lead to its account. Nor is one whose mailbox
     * name holds a character `PlainAddress` refuses, such as `%`, `!`, `@` or a letter outside ASCII.
     */
    public static function of(string $typed): ?self
    {
        $ascii = PlainAddress::inAscii($typed);

        if ($ascii === null || preg_match('/^(.*@)((?:[^@]*\.)?xn--[^@]*)$/iD', $ascii, $parts) !== 1) {
            return null;
        }

        $domain = idn_to_utf8($parts[2], IDNA_NONTRANSITIONAL_TO_UNICODE);

        if (! is_string($domain)) {
            return null;
        }

        $letters = $parts[1].$domain;

        return match (Str::lower($typed)) {
            Str::lower($ascii) => new self($ascii, $letters),
            Str::lower($letters) => new self($ascii, $ascii),
            default => null,
        };
    }

    /**
     * Whether an account holds this address, in either spelling.
     *
     * A database can find somebody else by it. MySQL compares an address by its base letters under
     * `utf8mb4_unicode_ci`, so `ada@exámple.com` finds the account of `ada@example.com`, which is another inbox.
     */
    public function isHeldBy(?object $account): bool
    {
        $held = PlainAddress::inAscii(HeldAddress::of($account) ?? '');

        return $held !== null && strcasecmp($held, $this->ascii) === 0;
    }
}
