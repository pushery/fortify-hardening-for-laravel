<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * The key a sign-in is counted under, hashed with the application key so that it names nobody.
 *
 * Fortify counts failed sign-ins in two places: its `LoginRateLimiter`, which the package replaces, and the `login`
 * rate limiter its installer writes into the application's `FortifyServiceProvider`, which `fortify.limiters.login`
 * puts on the sign-in route. Laravel keeps the count of that named limiter under an MD5 of the limiter's name and its
 * key, a value anyone can compute again from a guessed address and IP. Counted by the key {@see self::of()} returns,
 * it stands under the same HMAC the package's own limiter counts under:
 *
 *     RateLimiter::for('login', function (Request $request) {
 *         return Limit::perMinute(5)->by(LoginThrottleKey::of($request));
 *     });
 */
final class LoginThrottleKey
{
    /** The first twelve bytes of an IPv4 address in its IPv6 form, such as `::ffff:203.0.113.7`. */
    private const string IPV4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /** The request attribute that keeps the keys of an attempt, each by the username it was built for. */
    private const string REQUEST_ATTRIBUTE = 'fortify-hardening.login_throttle_key';

    /**
     * The key a sign-in attempt is counted under: the username as the database compares it, capitals and small letters
     * alike, and the client the attempt comes from, hashed.
     *
     * Spellings the database finds one account by share one count, and so do spellings that differ in case alone.
     * Whether an account holds the name changes nothing about that, because {@see ComparedName} reads it off the
     * database and looks no account up. The documentation lists the few exceptions, such as rare characters a collation
     * takes for one and still weighs apart.
     *
     * Where nothing tells how names are compared, an attempt counts under the account the user provider finds, and under
     * the lower-cased username where it finds none. So it is behind a user provider of the application's own that looks
     * accounts up in its own way, on a database other than MySQL, PostgreSQL and SQLite, where the database answers with
     * an error, as MySQL before 8.0 and PostgreSQL before 14 do each time, and for a name without a number where MySQL
     * looks accounts up by one. Spellings that find an account share one count there as well.
     *
     * An address that is looked up in two spellings has a key for each, and this is the one of the spelling the request
     * holds. {@see self::all()} gives both.
     *
     * Each key is built once per request, so the limiters that check and count one attempt ask once.
     *
     * An IPv4 address counts as it is, and an IPv4 address in its IPv6 form as the IPv4 address it carries. An IPv6
     * client counts by its /64, the network a single host is usually given, so that a host cannot start a count of
     * its own from each address in it.
     */
    public static function of(Request $request): string
    {
        $username = self::username($request);

        return self::built($request, $username)[$username];
    }

    /**
     * Every key a sign-in attempt counts under, one for each name {@see SignInSpelling} looks its account up by: the
     * typed one, and the other spelling of an address such as `ada@exámple.com` and `ada@xn--exmple-qta.com`.
     *
     * That way each attempt that finds an account counts under the name that account is found by, whatever else its
     * database takes for the same name. So the second spelling comes with no attempts of its own. An attempt is refused
     * where one of the counts is full.
     *
     * @return non-empty-list<string>
     */
    public static function all(Request $request): array
    {
        return array_values(array_unique(self::built($request, self::username($request))));
    }

    /** The throttle key as an HMAC under the application key: the same key gives the same value, and a guess cannot compute it. */
    public static function hash(string $throttleKey): string
    {
        return 'fortify-hardening:login:'.hash_hmac('sha256', $throttleKey, Container::getInstance()->make(Settings::class)->secret());
    }

    /** The username of an attempt, as the sign-in looks for it. */
    private static function username(Request $request): string
    {
        $username = $request->input(Fortify::username());

        // A value that is no single word, such as a list sent as `email[]=…`, reads as an empty name: the `login` limiter
        // above runs before the validation that refuses such a request, and a list turned into text would end the
        // request in an error page there.
        $username = is_scalar($username) ? (string) $username : '';

        // Fortify looks the username up in lower case where `fortify.lowercase_usernames` is on, and writes it into the
        // request that way between the limiter of the route and its own.
        return (bool) config('fortify.lowercase_usernames', false) ? Str::lower($username) : $username;
    }

    /**
     * The keys of an attempt by username, that of the other spelling of an address beside the one of the given username.
     *
     * The request keeps them. {@see SignInSpelling} puts the other spelling into it while a step runs, and an attempt
     * that fails there counts under the same keys as the check before it.
     *
     * @return non-empty-array<string>
     */
    private static function built(Request $request, string $username): array
    {
        $built = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        $built = is_array($built) ? array_filter($built, is_string(...)) : [];

        if (isset($built[$username])) {
            return $built;
        }

        $other = SignInSpelling::other($username);
        $client = self::client($request->ip());
        $built = [$username => self::hash(self::name($username).'|'.$client)];

        if ($other !== null) {
            $built[$other] = self::hash(self::name($other).'|'.$client);
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $built);

        return $built;
    }

    /** What a username counts as, by the rule {@see self::of()} states. */
    private static function name(string $username): string
    {
        if ($username === '') {
            return '';
        }

        $guard = self::guard();
        $provider = method_exists($guard, 'getProvider') ? $guard->getProvider() : null;
        $counted = null;

        if ($provider instanceof UserProvider) {
            $source = AccountSource::of($provider);
            $counted = ($source instanceof AccountSource ? ComparedName::of($source, $username) : null)
                ?? self::account($provider, $source, $username);
        }

        return $counted ?? Str::transliterate(Str::lower($username));
    }

    /**
     * The account a user provider finds for a username, the way Fortify's own limiter asks for it. Null when it finds
     * none, or the lookup ends in a database error, as it does for a word where the accounts are found by a number.
     */
    private static function account(UserProvider $provider, ?AccountSource $source, string $username): ?string
    {
        $lookUp = static fn (): ?Authenticatable => $provider->retrieveByCredentials([Fortify::username() => $username]);

        try {
            $identifier = ($source instanceof AccountSource ? $source->ask($lookUp) : $lookUp())?->getAuthIdentifier();
        } catch (QueryException) {
            return null;
        }

        return is_int($identifier) || is_string($identifier) ? 'user:'.$identifier : null;
    }

    /**
     * The guard Fortify signs in with, as the application binds it. Fortify's own sign-in steps take the same binding
     * as a `StatefulGuard`.
     */
    private static function guard(): StatefulGuard
    {
        return Container::getInstance()->make(StatefulGuard::class);
    }

    /** The client an attempt is counted for, by the rule {@see self::of()} states. */
    private static function client(?string $ip): string
    {
        if ($ip === null) {
            return '';
        }

        $packed = inet_pton($ip);

        // An IPv4 address counts as it is, and so does a value that is no address at all.
        if ($packed === false || strlen($packed) === 4) {
            return $ip;
        }

        if (str_starts_with($packed, self::IPV4_MAPPED_PREFIX)) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
