<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Http\Controllers;

use Illuminate\Contracts\Auth\PasswordBroker;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Override;
use Pushery\FortifyHardening\Support\EitherSpellingPasswordBroker;
use Pushery\FortifyHardening\Support\ResetAccounts;

/**
 * Fortify's endpoint for a reset link, which finds an account by either spelling of the domain of its address.
 *
 * @internal
 */
final class EitherSpellingPasswordResetLinkController extends PasswordResetLinkController
{
    public function __construct(private readonly ResetAccounts $accounts) {}

    #[Override]
    protected function broker(): PasswordBroker
    {
        return new EitherSpellingPasswordBroker(parent::broker(), $this->accounts);
    }
}
