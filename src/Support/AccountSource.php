<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Closure;
use Illuminate\Auth\DatabaseUserProvider;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Database\Connection;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The connection and the table a user provider looks accounts up in.
 *
 * Both are read off the provider, because an application can hand them to it in code, and its configuration then names
 * neither.
 *
 * @internal
 */
final readonly class AccountSource
{
    private function __construct(public Connection $connection, public string $table) {}

    /**
     * The source of a provider that looks accounts up as Laravel's own two do, by comparing the name with its column.
     * One that extends either and leaves the lookup alone does so too. Null for any other.
     */
    public static function of(UserProvider $provider): ?self
    {
        $lookup = new ReflectionMethod($provider, 'retrieveByCredentials')->getDeclaringClass()->getName();

        if ($provider instanceof EloquentUserProvider && $lookup === EloquentUserProvider::class) {
            $model = $provider->createModel();

            return new self($model->getConnection(), $model->getTable());
        }

        if (! $provider instanceof DatabaseUserProvider || $lookup !== DatabaseUserProvider::class) {
            return null;
        }

        // The provider of the `database` driver keeps both to itself.
        $connection = new ReflectionProperty(DatabaseUserProvider::class, 'connection')->getValue($provider);
        $table = new ReflectionProperty(DatabaseUserProvider::class, 'table')->getValue($provider);

        return $connection instanceof Connection && is_string($table) ? new self($connection, $table) : null;
    }

    /**
     * What a question to this connection gives. Where a transaction is open the question runs in a savepoint, because
     * PostgreSQL aborts the transaction around a failed statement.
     *
     * @template TAnswer of object|int|string|null
     *
     * @param  Closure(): TAnswer  $question
     * @return TAnswer
     */
    public function ask(Closure $question): object|int|string|null
    {
        return $this->connection->transactionLevel() > 0 ? $this->connection->transaction($question) : $question();
    }
}
