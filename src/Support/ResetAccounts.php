<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Laravel\Fortify\Fortify;

/**
 * The accounts Fortify resets a password of, looked up where its password broker looks.
 *
 * @internal
 */
final readonly class ResetAccounts
{
    public function __construct(
        private PasswordBrokerFactory $brokers,
        private AuthManager $auth,
        private Config $config,
        private HeldSpelling $spelling,
    ) {}

    /** The account a typed address leads to, in either spelling of its domain. */
    public function find(string $typed): ?Authenticatable
    {
        return $this->lookUp($this->spelling($typed));
    }

    /** The spelling the account of a typed address holds it in, or the typed one. */
    public function spelling(string $typed): string
    {
        return $this->spelling->of($typed, $this->lookUp(...));
    }

    /**
     * The account an address names, in the spelling it is given.
     *
     * Laravel's broker, and a broker of the application's that hands getUser() on to it, answer for themselves. A
     * broker that implements the contract alone cannot be asked, so the account comes from the user provider its
     * configuration names, which is where Laravel's broker looks it up.
     */
    private function lookUp(string $address): ?Authenticatable
    {
        $name = $this->brokerName();
        $broker = $this->brokers->broker($name);
        $credentials = [Fortify::email() => $address];

        $user = method_exists($broker, 'getUser')
            ? $broker->getUser($credentials)
            : $this->auth->createUserProvider($this->providerOf($name))?->retrieveByCredentials($credentials);

        return $user instanceof Authenticatable ? $user : null;
    }

    /** The user provider a broker's configuration names, or null for the application's default provider. */
    private function providerOf(?string $broker): ?string
    {
        $provider = $this->config->get("auth.passwords.{$broker}.provider");

        return is_string($provider) ? $provider : null;
    }

    /** The broker Fortify resets with, as its configuration names it. */
    private function brokerName(): ?string
    {
        $name = $this->config->get('fortify.passwords');

        return is_string($name) ? $name : null;
    }
}
