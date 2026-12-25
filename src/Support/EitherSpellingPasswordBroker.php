<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Contracts\Auth\PasswordBroker;
use Laravel\Fortify\Fortify;
use Override;
use SensitiveParameter;

/**
 * The password broker Fortify resets with, asked for the account in the spelling that account holds its address in.
 *
 * The request keeps the address as it was typed, so a refused form comes back with that.
 *
 * @internal
 */
final readonly class EitherSpellingPasswordBroker implements PasswordBroker
{
    public function __construct(
        private PasswordBroker $broker,
        private ResetAccounts $accounts,
    ) {}

    /**
     * @param  array<array-key, mixed>  $credentials  the address, as Fortify takes it from the request
     * @return mixed the status of the broker, which the contract leaves untyped
     */
    #[Override]
    public function sendResetLink(#[SensitiveParameter] array $credentials, ?Closure $callback = null): mixed
    {
        return $this->broker->sendResetLink($this->inTheHeldSpelling($credentials), $callback);
    }

    /**
     * @param  array<array-key, mixed>  $credentials  the address, the password and the token, as Fortify takes them from the request
     * @return mixed the status of the broker, which the contract leaves untyped
     */
    #[Override]
    public function reset(#[SensitiveParameter] array $credentials, Closure $callback): mixed
    {
        return $this->broker->reset($this->inTheHeldSpelling($credentials), $callback);
    }

    /**
     * @param  array<array-key, mixed>  $credentials
     * @return array<array-key, mixed>
     */
    private function inTheHeldSpelling(#[SensitiveParameter] array $credentials): array
    {
        $typed = $credentials[Fortify::email()] ?? null;

        return is_string($typed) ? [...$credentials, Fortify::email() => $this->accounts->spelling($typed)] : $credentials;
    }
}
