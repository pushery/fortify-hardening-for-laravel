<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * One value for the spellings of a sign-in name that can find the same account, read off the database and not off an
 * account.
 *
 * A database can take two spellings for one name. Under `utf8mb4_unicode_ci` on MySQL these are `ada@example.com`,
 * `ADA@example.com` and `adá@example.com`, and no table outside the server lists all of them. So the server is asked:
 * `weight_string()` is what MySQL compares a text by, and PostgreSQL hashes a value the way its type and its collation
 * compare it. The question names the column the accounts are looked up in, whose type and collation the typed name then
 * takes, and reads no row of it. A few rare characters have two values although the server takes them for one, such as
 * `ゝ` and `ヽ` under `utf8mb4_ja_0900_as_cs`.
 *
 * Capitals and small letters count as the same, also where the column tells them apart, as far as the server's own
 * `lower()` knows them. The application's own sign-in callback may not tell them apart, and each way to write a name
 * would then have a value of its own.
 *
 * @internal
 */
final readonly class ComparedName
{
    /**
     * The longest name the server is asked about, in bytes. A name is weighed before any limit applies, and that costs
     * MySQL several times its length.
     */
    private const int LONGEST = 2048;

    /**
     * What each server answers for the name `typed`, which takes the place of a value of the column `held`.
     *
     * MySQL knows the collations named here from 8.0 on, and PostgreSQL `hash_record_extended()` from 14 on. An older
     * server refuses the question, and then nothing tells how names are compared.
     *
     * Every collation of MySQL but the `0900` ones and `binary` fills the shorter of two names up with spaces before
     * it compares them. So the weights of spaces at the end are left out, and two names a column tells apart by such
     * spaces can share a value. `left(typed, 0)` gives the space that is weighed for that the collation of the column.
     *
     * A collation that ends in `_ci` takes capitals and small letters for one by itself, and under any other the name
     * is weighed in lower case. The `0900_as_cs` collations are the exception: they take an I with a dot above in one
     * character and in two for the same, and `lower()` tells the two apart. `utf8mb4_0900_ai_ci` weighs the name in
     * their place. The name takes that collation from the empty text behind it and stays as it was typed: a comparison
     * reads it up to the first byte that is no text, and `convert()` would answer with null for it.
     *
     * The texts the name of a collation is compared with carry `_utf8mb4`. On a connection set to `utf8` with
     * `utf8_unicode_ci`, the default of Laravel up to 5.3, MySQL refuses to compare them without it.
     *
     * In a column of numbers, whose coercibility is 5, `typed` is the number the server reads from the name, as it
     * reads it to find an account: `4711`, `04711` and `4711x` are one. A name without a number reads as 0 and gets no
     * answer. It finds an account that holds a 0 and no other, and all such names would share one count.
     *
     * A name `weight_string()` answers with null has the empty value, and all of those share it. MariaDB compares in
     * ways of its own and gives no answer.
     *
     * PostgreSQL hashes a text in lower case under the collation of the column, and any other value the way its type
     * compares it. A `citext` compares under the collation of the database whatever collation its column has, so its
     * name goes to lower case under that one. A `numeric` keeps the zeros it was written with, so `4711.0` and
     * `4711.00` are one number in two texts.
     */
    private const array ANSWERS = [
        'mysql' => "case when version() like _utf8mb4'%MariaDB%' then null "
            .'when coercibility(held) = 5 then sha2(nullif(typed + 0e0, 0), 256) '
            ."when collation(typed) like _utf8mb4'%0900_as_cs%' then coalesce(sha2(trim(trailing "
            ."weight_string(_utf8mb4' ' collate utf8mb4_0900_ai_ci) from weight_string(concat(typed, "
            ."_utf8mb4'' collate utf8mb4_0900_ai_ci))), 256), '') "
            ."else coalesce(sha2(trim(trailing weight_string(concat(left(typed, 0), ' ')) from weight_string("
            ."trim(trailing if(collation(typed) like _utf8mb4'%0900%', '', ' ') from "
            ."if(right(collation(typed), 3) = _utf8mb4'_ci', typed, lower(typed))))), 256), '') end as compared",
        'pgsql' => "case when pg_typeof(typed)::oid in (select oid from pg_type where typname = 'citext') "
            .'then hashtextextended(lower(typed::text collate "default"), 0) '
            .'when pg_typeof(typed)::oid in (select oid from pg_type where typcollation > 0) '
            .'then hashtextextended(lower(typed::text), 0) else hash_record_extended(row(typed), 0) end as compared',
    ];

    /**
     * The value of a name. It cannot depend on whether the name has an account, because no account is looked up.
     *
     * Null where the source tells nothing about it: on an engine without an answer here, where the server answers with
     * an error, and for a name without a number where MySQL looks accounts up by one.
     */
    public static function of(AccountSource $source, string $name): ?string
    {
        $engine = $source->connection->getDriverName();
        $answer = self::ANSWERS[$engine] ?? null;

        if ($answer === null && $engine !== 'sqlite') {
            return null;
        }

        // All names longer than that share one value, so none has a count of its own.
        if (strlen($name) > self::LONGEST) {
            return 'too long';
        }

        return $answer === null ? self::onSqlite($name) : self::ask($source, $name, $answer);
    }

    /**
     * The value on SQLite, which needs no question. It compares a text byte by byte, and the two other collations it
     * brings leave out the case of ASCII letters or the spaces at the end. A column of numbers takes every way to write
     * a number for the same one.
     */
    private static function onSqlite(string $name): string
    {
        return is_numeric($name) ? (string) abs((float) $name) : Str::lower(rtrim($name, ' '));
    }

    /**
     * The answer of the server for a name, or null where it has none or answers with an error.
     *
     * The name takes the place of the column in a row that holds no account, so the server reads and compares the name
     * as it does when it looks for an account.
     *
     * @param  literal-string  $compared
     */
    private static function ask(AccountSource $source, string $name, string $compared): ?string
    {
        $column = $source->connection->table($source->table)->select(Fortify::username().' as held')->whereRaw('1 = 0');
        $typed = $source->connection->query()
            ->fromSub($source->connection->query()->selectRaw('1 as one'), 'one')
            ->leftJoinSub($column, 'names', static fn (JoinClause $join): JoinClause => $join->whereRaw('1 = 1'))
            ->selectRaw('held, coalesce(held, ?) as typed', [$name]);
        $question = $source->connection->query()->fromSub($typed, 'typed_names')->selectRaw($compared);

        try {
            $answer = $source->ask(static function () use ($question): int|string|null {
                $compared = $question->value('compared');

                return is_int($compared) || is_string($compared) ? $compared : null;
            });
        } catch (QueryException) {
            return null;
        }

        return $answer === null ? null : (string) $answer;
    }
}
