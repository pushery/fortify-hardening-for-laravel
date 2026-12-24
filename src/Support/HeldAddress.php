<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Laravel\Fortify\Fortify;
use Stringable;

/**
 * The address an account holds, read from the field `fortify.email` names.
 *
 * A model can cast its address to an object, whose text counts.
 *
 * @internal
 */
final readonly class HeldAddress
{
    /** The address as the account writes it, or null where there is no account or it names none. */
    public static function of(?object $account): ?string
    {
        $held = data_get($account, Fortify::email());

        if ($held instanceof Stringable) {
            $held = (string) $held;
        }

        return is_string($held) && $held !== '' ? $held : null;
    }
}
