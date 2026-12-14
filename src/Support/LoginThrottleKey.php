<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Container\Container;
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

    /** The request attribute that keeps the key of an attempt, with the username it was built for. */
    private const string REQUEST_ATTRIBUTE = 'fortify-hardening.login_throttle_key';

    /**
     * The key a sign-in attempt is counted under: the account the username belongs to, or the lower-cased username
     * where there is none, and the client the attempt comes from, hashed.
     *
     * The account is the one the user provider of Fortify's guard finds for the username, as Fortify's own limiter
     * finds it from release 1.45.0 on. Every spelling the provider finds that account for, such as one a database
     * collation compares as equal, then shares one count. A username without an account counts as the name, and so
     * does one whose lookup ends in a database error. The key is built once per request and username, so the limiters
     * that check and count one attempt look the account up once.
     *
     * An IPv4 address counts as it is, and an IPv4 address in its IPv6 form as the IPv4 address it carries. An IPv6
     * client counts by its /64, the network a single host is usually given, so that a host cannot start a count of
     * its own from each address in it.
     */
    public static function of(Request $request): string
    {
        $username = $request->input(Fortify::username());
        $built = $request->attributes->get(self::REQUEST_ATTRIBUTE);

        if (is_array($built) && array_key_exists('username', $built) && $built['username'] === $username && isset($built['key']) && is_string($built['key'])) {
            return $built['key'];
        }

        $client = self::client($request->ip());
        $account = is_string($username) && $username !== '' ? self::account($username) : null;
        $key = self::hash($account === null
            ? Str::transliterate(self::username($request).'|'.$client)
            : 'user:'.$account.'|'.$client);

        $request->attributes->set(self::REQUEST_ATTRIBUTE, ['username' => $username, 'key' => $key]);

        return $key;
    }

    /** The throttle key as an HMAC under the application key: the same key gives the same value, and a guess cannot compute it. */
    public static function hash(string $throttleKey): string
    {
        return 'fortify-hardening:login:'.hash_hmac('sha256', $throttleKey, Container::getInstance()->make(Settings::class)->secret());
    }

    /**
     * The identifier of the account the user provider of Fortify's guard finds for a username, the way Fortify's own
     * limiter asks for it. Null when the guard has no user provider, the provider finds no account, or the lookup ends
     * in a database error.
     */
    private static function account(string $username): ?string
    {
        $guard = self::guard();
        $provider = method_exists($guard, 'getProvider') ? $guard->getProvider() : null;

        if (! $provider instanceof UserProvider) {
            return null;
        }

        try {
            $identifier = $provider->retrieveByCredentials([
                Fortify::username() => (bool) config('fortify.lowercase_usernames', false) ? Str::lower($username) : $username,
            ])?->getAuthIdentifier();
        } catch (QueryException) {
            return null;
        }

        return is_int($identifier) || is_string($identifier) ? (string) $identifier : null;
    }

    /**
     * The guard Fortify signs in with, as the application binds it. Fortify's own sign-in steps take the same binding
     * as a `StatefulGuard`.
     */
    private static function guard(): StatefulGuard
    {
        return Container::getInstance()->make(StatefulGuard::class);
    }

    /**
     * The username of an attempt, lower-cased. A value that is no single word, such as a list sent as `email[]=…`, reads
     * as an empty name: the `login` limiter above runs before the validation that refuses such a request, and a list
     * turned into text would end the request in an error page there.
     */
    private static function username(Request $request): string
    {
        $value = $request->input(Fortify::username());

        return is_scalar($value) ? Str::lower((string) $value) : '';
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
