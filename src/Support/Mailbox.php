<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Encoder\IdnAddressEncoder;
use Symfony\Component\Mime\Exception\ExceptionInterface;

/**
 * The inbox an address reaches, as a key to count mails under. It is never an identity: an account keeps
 * its address as it was typed.
 *
 * An address has one key in all of these spellings:
 *
 *  - Whitespace of every kind at either end, a no-break space included, and upper or lower case.
 *  - A `+tag` in the local part, since most providers deliver such a spelling to the same inbox.
 *  - The dots in the local part of a Gmail address, which Gmail ignores, and its domain written as
 *    `googlemail.com`, which is read as `gmail.com`. Under any other domain a dot stays, since a dot there
 *    can name another inbox.
 *  - Quotes around the local part or a word of it, and a backslash inside them: `"ada"@example.com` and
 *    `"a\da"@example.com` mean `ada@example.com`.
 *  - A comment in the domain, and a space before the `@` or a dot. RFC 5322 counts neither to the address, so
 *    `ada@example(x).com` and `ada @example.com` mean `ada@example.com` as well.
 *  - An address in angle brackets with a name in front of it, as in `Ada <ada@example.com>`. Quotes and comments can
 *    hold such brackets as well, and the address in them counts where the mailer sends to that one.
 *  - A domain the mailer rewrites when it sends, such as one in full-width letters, and one in another script
 *    beside its `xn--` form. A dot it writes at the end of a domain is dropped.
 *
 * The last four are read only where the mailer takes the value for an address, and any other value keeps the rest of
 * its spelling. A plus that opens the local part stays, and so do the dots of a local part made of nothing else,
 * where dropping them would leave the local part empty.
 *
 * The key names the inbox a notification to the address reaches. A mailable, and a notification whose route gives the
 * address a name, hand the address on unread, and with `symfony/mime` before 7.4.27, 8.1.15 and 8.2.2 they can reach
 * another inbox: `ada@example(<eve@example.org>).com` counts as `eve@example.org` there, where a notification goes,
 * and they send to `ada@example.com`.
 *
 * An address inside a mailbox name, as in `ada%example.com@localhost`, is not read, and neither are the many ways to
 * write an IPv6 address as the domain. The registration takes neither: `Rules\PlainAddress` refuses both.
 *
 * A value without an `@`, such as a username, is only trimmed and written in lower case.
 *
 * A value over 254 bytes is not read at all, and all such values share one key. No mail server takes an address that
 * long, and counted by its spelling each would have a budget of its own.
 */
final readonly class Mailbox
{
    /** The most bytes of an address a path holds: 256 with its angle brackets (RFC 5321). */
    private const int LONGEST_ADDRESS = 254;

    /** The key of every longer value. No other key has a capital letter, since each is written in lower case. */
    private const string TOO_LONG = 'LONGER-THAN-AN-ADDRESS@';

    /** The domains Gmail delivers for, and the one each is counted as. */
    private const array GMAIL = ['gmail.com' => 'gmail.com', 'googlemail.com' => 'gmail.com'];

    /**
     * What an address carries beside the characters it means, each replaced by its first group: a quoted word by
     * its content, a comment, with the comments inside it, and whitespace by nothing. Then a backslash, which
     * belongs inside quotes, by the character it escapes.
     */
    private const array DECORATION = [
        '/"((?:[^"\\\\]++|\\\\.)*+)"|(\((?:[^()\\\\]++|\\\\.|(?2))*+\))|[ \t\r\n]++/s',
        '/\\\\(.)/s',
    ];

    public static function of(string $address): string
    {
        // Ahead of every other step, since reading a value takes longer the longer it is.
        if (strlen($address) > self::LONGEST_ADDRESS) {
            return self::TOO_LONG;
        }

        $mailbox = Str::lower(self::plain(Str::trim($address)));
        $at = strrpos($mailbox, '@');

        if ($at === false) {
            return $mailbox;
        }

        $local = substr($mailbox, 0, $at);
        $domain = substr($mailbox, $at + 1);
        $plus = strpos($local, '+');

        if ($plus !== false && $plus > 0) {
            $local = substr($local, 0, $plus);
        }

        if (array_key_exists($domain, self::GMAIL)) {
            $domain = self::GMAIL[$domain];
            $undotted = str_replace('.', '', $local);
            $local = $undotted === '' ? $local : $undotted;
        }

        return $local.'@'.$domain;
    }

    /**
     * The address in its plain form, its domain in ASCII as the mailer writes it. It is read with
     * `Address::create()`, as the mailer reads the recipient of a notification, and a value that method refuses,
     * a username among them, stays as it is.
     */
    private static function plain(string $address): string
    {
        try {
            $taken = Address::create($address)->getAddress();
            $written = new IdnAddressEncoder()->encodeString(preg_replace(self::DECORATION, '$1', $taken) ?? $taken);

            // A full stop of another script at the end of a domain is written as a dot, which names the same domain.
            return rtrim($written, '.');
        } catch (ExceptionInterface) {
            return $address;
        }
    }
}
