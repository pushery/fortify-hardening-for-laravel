<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\DatabaseUserProvider;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\QueryException;
use Laravel\Fortify\Fortify;

/**
 * The accounts behind the guard Fortify signs users in with.
 *
 * @internal
 */
final readonly class Accounts
{
    /** What PostgreSQL reports where the encoding of the database has no such letter, as an SQLSTATE. */
    private const array LETTERS_REFUSED_ON_POSTGRESQL = ['22P05', '22021'];

    /**
     * What MySQL and MariaDB report where the character set of the column has no such letter: an illegal mix of
     * collations, and a conversion between two of them that is impossible.
     */
    private const array LETTERS_REFUSED_ON_MYSQL = [1267, 1270, 1271, 3988];

    public function __construct(
        private AuthManager $auth,
        private Container $container,
        private Settings $settings,
    ) {}

    /**
     * The account the user provider finds for an address, as Fortify's password reset asks for it: under
     * `fortify.email`, which is also the field people sign in with unless they sign in with a username of their own.
     */
    public function find(string $address): ?Authenticatable
    {
        return $this->auth
            ->createUserProvider($this->settings->userProvider())
            ?->retrieveByCredentials([Fortify::email() => $address]);
    }

    /**
     * What a lookup finds for one spelling of an address, or `$refused` where the database refuses to look for it: a
     * column in a character set that cannot write the address, such as `ascii` on MySQL, ends the lookup in an error,
     * and no account in it holds the address. Every other error says nothing about the accounts, so it stays one.
     *
     * The caller goes on with the other spelling. Where a transaction is open the lookup runs in a savepoint, because
     * PostgreSQL aborts the transaction around a failed statement.
     *
     * @template TAccount of object
     * @template TRefused of false|null
     *
     * @param  Closure(): ?TAccount  $lookUp
     * @param  TRefused  $refused  null reads like a lookup that finds nobody, and false tells the two apart
     * @return TAccount|TRefused|null
     */
    public function unlessRefused(Closure $lookUp, ?false $refused = null): object|false|null
    {
        $connection = $this->connection();

        try {
            return $connection->transactionLevel() > 0 ? $connection->transaction($lookUp) : $lookUp();
        } catch (QueryException $exception) {
            return $this->refusesTheLetters($exception) ? $refused : throw $exception;
        }
    }

    /**
     * The connection the accounts live on: the one the model of an Eloquent user provider queries, the one the
     * configuration of a database user provider names, or the default one. A provider of the application's own can
     * read from another connection, and nothing here tells which: one that extends neither of these two, and one that
     * extends the database provider and is given its connection in code.
     */
    public function connection(): ConnectionInterface
    {
        $provider = $this->auth->createUserProvider($this->settings->userProvider());

        if ($provider instanceof EloquentUserProvider) {
            return $provider->createModel()->getConnection();
        }

        return $this->container->make(ConnectionResolverInterface::class)
            ->connection($provider instanceof DatabaseUserProvider ? $this->settings->userProviderConnection() : null);
    }

    private function refusesTheLetters(QueryException $exception): bool
    {
        return in_array($exception->errorInfo[0] ?? null, self::LETTERS_REFUSED_ON_POSTGRESQL, true)
            || in_array($exception->errorInfo[1] ?? null, self::LETTERS_REFUSED_ON_MYSQL, true);
    }
}
