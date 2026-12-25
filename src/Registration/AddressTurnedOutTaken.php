<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Registration;

use Illuminate\Notifications\Notification;
use RuntimeException;
use Throwable;

/**
 * Thrown by an account creator that found the address taken after the registrar had found it free.
 *
 * The registrar looks the address up and only then creates the account, so two requests for one new
 * address can both find it free. The second creation then fails, at the database's unique index or
 * at a `unique` rule the creator still carries. A creator that recognizes the second case throws
 * this, and the registrar treats the address as taken: it notifies the holder and gives the same
 * answer as for any other registration.
 *
 * A creator can also hold back an address no account has, such as one an account has just left. The
 * notice would tell its reader that they have an account, so the creator names the notification that
 * goes out in its place. Throw this before the password is hashed: the registrar pays the hash, as it
 * does for every taken address. A creator that has hashed it lets the exception of the unique index
 * through instead, which costs no second one.
 */
final class AddressTurnedOutTaken extends RuntimeException
{
    public function __construct(
        string $message = 'The address is taken.',
        int $code = 0,
        ?Throwable $previous = null,
        /** The notification that goes out in place of the notice, or null for the notice itself. */
        public readonly ?Notification $notice = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
