<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Override;
use Symfony\Component\Mime\Encoder\IdnAddressEncoder;
use Symfony\Component\Mime\Exception\ExceptionInterface;

/**
 * Takes a plain address: written in printable ASCII, with a mailbox name that holds no other address, and without an IP
 * address in brackets behind the `@`.
 *
 * A database can take two addresses for one. MySQL and MariaDB compare them by their base letters under
 * `utf8mb4_unicode_ci`, the collation Laravel gives a connection to them by default, so `ada@exámple.com` finds the
 * account of `ada@example.com`, although the two are inboxes of two people. The notice about the attempt then goes to
 * the second one, and that nothing arrives at the first tells whoever reads mail there that the second is taken.
 *
 * A domain outside ASCII has an ASCII form that names the same inbox, `xn--exmple-qta.com` here, which the mailer
 * sends to as well. The refusal names the address in that form. An address without one, such as one whose mailbox name
 * is outside ASCII, is refused with the message of the `email` rule.
 *
 * One inbox can be reached by many spellings of two more kinds, and each would get mails of its own. A mail server that
 * takes the domain for its own name can read another address in a mailbox name with `%`, `!` or `@`: a Postfix with its
 * default settings sends a mail for `ada%example.com@localhost`, `example.com!ada@localhost` and
 * `"ada@example.com"@localhost` on to `ada@example.com`. An IP address in brackets as the domain is the other kind, since
 * an IPv6 address can be written in many ways. Both are refused with the message of the `email` rule.
 */
final readonly class PlainAddress implements ValidationRule
{
    /** The longest a host name can be, written without the dot at its end (RFC 1035). */
    private const int LONGEST_HOST_NAME = 253;

    /**
     * @param  mixed  $value  the value of the field, which a validator hands every rule untyped
     */
    #[Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || self::isPlain($value)) {
            return;
        }

        $written = self::inAscii($value);

        if ($written === null) {
            $fail('validation.email')->translate();

            return;
        }

        $fail('fortify-hardening::messages.registration.ascii_address')->translate(['address' => $written]);
    }

    /**
     * The address with its domain in ASCII, as the mailer writes it, or null where that gives no address this rule takes.
     *
     * A domain over 253 characters, as typed, is null as well, and is never handed to the encoder. The time ICU needs for
     * a domain grows with the square of its length, and the sign-in limiter asks for this value before it counts the
     * request.
     */
    public static function inAscii(string $address): ?string
    {
        $at = strrpos($address, '@');

        if ($at !== false && Str::length(substr($address, $at + 1)) > self::LONGEST_HOST_NAME) {
            return null;
        }

        try {
            // A full stop of another script at the end of a domain is written as a dot, which names the same domain.
            $written = rtrim(new IdnAddressEncoder()->encodeString($address), '.');
        } catch (ExceptionInterface) {
            return null;
        }

        // The oldest symfony/mime the package allows writes a domain without an ASCII form as nothing.
        return self::isPlain($written) && ! str_ends_with($written, '@') ? $written : null;
    }

    private static function isPlain(string $address): bool
    {
        if (preg_match('/[^\x20-\x7E]/', $address) !== 0) {
            return false;
        }

        $at = strrpos($address, '@');

        return $at === false || (strpbrk(substr($address, 0, $at), '%!@') === false && ! str_contains(substr($address, $at), '['));
    }
}
