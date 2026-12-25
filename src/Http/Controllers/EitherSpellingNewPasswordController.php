<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Http\Controllers;

use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\Auth\StatefulGuard;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Override;
use Pushery\FortifyHardening\Support\EitherSpellingPasswordBroker;
use Pushery\FortifyHardening\Support\ResetAccounts;

/**
 * Fortify's endpoint for a new password, which finds an account by either spelling of the domain of its address.
 *
 * @internal
 */
final class EitherSpellingNewPasswordController extends NewPasswordController
{
    public function __construct(StatefulGuard $guard, private readonly ResetAccounts $accounts)
    {
        parent::__construct($guard);
    }

    #[Override]
    protected function broker(): PasswordBroker
    {
        return new EitherSpellingPasswordBroker(parent::broker(), $this->accounts);
    }
}
