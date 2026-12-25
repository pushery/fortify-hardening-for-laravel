<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Contracts\Config\Repository;
use Pushery\FortifyHardening\Http\Requests\RegistrationRequest;
use Pushery\FortifyHardening\Notifications\AccountAlreadyExistsNotification;
use UnitEnum;

/**
 * The package's settings, read with the defaults the shipped config file carries.
 *
 * Every read falls back to the shipped default when the key is missing or holds a value of the wrong
 * type. A host whose configuration is cached never has the package config merged in, so the
 * fallback here is what such a host runs on, and it has to agree with config/fortify-hardening.php.
 */
final readonly class Settings
{
    public const int DEFAULT_MAX_MAILS_PER_HOUR = 1;

    public const int DEFAULT_TIMEBOX_MICROSECONDS = 1_000_000;

    /** The minimum Laravel's guard falls back to when `auth.timebox_duration` is unset. */
    public const int LARAVEL_TIMEBOX_MICROSECONDS = 200_000;

    public function __construct(private Repository $config) {}

    public function neutralizesPasswordResetLink(): bool
    {
        return $this->boolean('fortify-hardening.password_reset_link.enabled', true);
    }

    public function neutralizesPasswordReset(): bool
    {
        return $this->boolean('fortify-hardening.password_reset.enabled', true);
    }

    public function hardensRegistration(): bool
    {
        return $this->boolean('fortify-hardening.registration.enabled', true);
    }

    public function hashesLoginKeys(): bool
    {
        return $this->boolean('fortify-hardening.hashed_login_keys.enabled', true);
    }

    public function keepsTwoFactorCodesPerAccount(): bool
    {
        return $this->boolean('fortify-hardening.two_factor_codes.enabled', true);
    }

    /** The cache store the marks of used two-factor codes stand in, or null for the default store. */
    public function twoFactorCodeStore(): ?string
    {
        $value = $this->config->get('fortify-hardening.two_factor_codes.store');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The stores a failover store reads and writes in its place, each name once, or none for a store of another driver.
     *
     * A failover store reads from the first of its stores that answers and writes to the first that takes the write,
     * so an entry a later store took while one before it failed is found only where that store is asked by name. A
     * failover store among them stands for its own stores, and a failover store that names itself, or a store named
     * twice, is read once. Null names the default store.
     *
     * @return list<string>
     */
    public function storesBehindFailover(?string $store): array
    {
        $default = $this->config->get('cache.default');
        $first = $store ?? (is_string($default) ? $default : '');
        $names = [$first];
        $read = [];
        $behind = [];

        while ($names !== []) {
            $name = array_shift($names);

            if (in_array($name, $read, true)) {
                continue;
            }

            $read[] = $name;
            $listed = $this->failoverStoresOf($name);

            if ($listed !== null) {
                $names = [...$names, ...$listed];
            } elseif ($name !== $first) {
                $behind[] = $name;
            }
        }

        return $behind;
    }

    /** The cache store the notes of completed password resets stand in, `cache.state_store`, or null for the default store. */
    public function stateStore(): ?string
    {
        $value = $this->config->get('fortify-hardening.cache.state_store');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** The window of two-factor codes Fortify's options name, in steps of the clock, or null for the engine's own. */
    public function twoFactorWindow(): ?int
    {
        $value = $this->config->get('fortify-options.two-factor-authentication.window');

        return is_int($value) ? $value : null;
    }

    /**
     * The form request that validates a registration, the same way for a free address and a taken one.
     */
    public function registrationRequest(): string
    {
        return $this->string('fortify-hardening.registration.request', RegistrationRequest::class);
    }

    /**
     * The route the neutral answer to a registration redirects to.
     */
    public function redirectRoute(): string
    {
        return $this->string('fortify-hardening.registration.redirect_route', 'login');
    }

    /**
     * The route the notice to the holder of a taken address links to.
     */
    public function signInRoute(): string
    {
        return $this->string('fortify-hardening.registration.sign_in_route', 'login');
    }

    /**
     * The notification the holder of a taken address receives.
     */
    public function noticeNotification(): string
    {
        return $this->string('fortify-hardening.registration.notification', AccountAlreadyExistsNotification::class);
    }

    /**
     * The channels that notification goes out on.
     *
     * @return list<string>
     */
    public function noticeChannels(): array
    {
        $channels = $this->config->get('fortify-hardening.registration.notice_channels');

        if (! is_array($channels)) {
            return ['mail'];
        }

        $names = [];

        foreach ($channels as $channel) {
            if (is_string($channel)) {
                $names[] = $channel;
            }
        }

        return $names;
    }

    /**
     * Whether the notice says that a forgotten password can be reset.
     */
    public function noticeMentionsPasswordReset(): bool
    {
        return $this->boolean('fortify-hardening.registration.notice_mentions_password_reset', true);
    }

    /**
     * How many mails the registration form may send to one address within an hour.
     */
    public function maxMailsPerHour(): int
    {
        $value = $this->config->get('fortify-hardening.registration.max_mails_per_hour');

        return is_int($value) && $value >= 1 ? $value : self::DEFAULT_MAX_MAILS_PER_HOUR;
    }

    /**
     * The minimum duration, in microseconds, of a failed sign-in, a reset-link request, a failed
     * password reset and a registration, or 0 to leave Laravel's own in place.
     */
    public function timeboxMicroseconds(): int
    {
        $value = $this->config->get('fortify-hardening.timebox.microseconds');

        return is_int($value) && $value >= 0 ? $value : self::DEFAULT_TIMEBOX_MICROSECONDS;
    }

    /**
     * The minimum duration, in microseconds, the guard holds a failed sign-in to: `auth.timebox_duration`,
     * which the package raises to the value above unless the application sets it, or Laravel's own where
     * it is unset or holds no duration.
     */
    public function guardTimeboxMicroseconds(): int
    {
        return $this->guardTimeboxAsSet() ?? self::LARAVEL_TIMEBOX_MICROSECONDS;
    }

    /**
     * Whether `auth.timebox_duration` holds a duration, which the package then leaves as it is.
     */
    public function guardTimeboxIsSet(): bool
    {
        return $this->guardTimeboxAsSet() !== null;
    }

    /**
     * The cache store Laravel's rate limiter counts in, `cache.limiter`, or null for the default
     * store.
     */
    public function limiterStore(): ?string
    {
        $value = $this->config->get('cache.limiter');

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The guard Fortify signs users in with, whose user provider finds an existing account.
     */
    public function fortifyGuard(): string
    {
        return $this->string('fortify.guard', 'web');
    }

    /**
     * The user provider behind that guard: the one the guard names, or the one `auth.defaults.provider` names, which
     * Laravel takes for a guard without one. Null where neither names any.
     */
    public function userProvider(): ?string
    {
        $provider = $this->string(
            'auth.guards.'.$this->fortifyGuard().'.provider',
            $this->string('auth.defaults.provider', ''),
        );

        return $provider === '' ? null : $provider;
    }

    /**
     * The database connection the configuration of that user provider names, by its name or by an enum, where Laravel's
     * `database` driver reads the accounts. Null where it names none, and the driver reads the default connection.
     */
    public function userProviderConnection(): UnitEnum|string|null
    {
        $connection = $this->config->get('auth.providers.'.$this->userProvider().'.connection');

        return $connection instanceof UnitEnum || (is_string($connection) && $connection !== '') ? $connection : null;
    }

    /** The application key, which keys the hashes the package puts into cache keys. Empty where none is set. */
    public function secret(): string
    {
        $key = $this->config->get('app.key');

        return is_string($key) ? $key : '';
    }

    public function lowercasesUsernames(): bool
    {
        return $this->boolean('fortify.lowercase_usernames', false);
    }

    /**
     * Whether people sign in with their address: `fortify.username` names the field `fortify.email` names, the
     * one Fortify's password reset finds an account under. With a username of its own, a registration carries
     * two values that can each be taken.
     */
    public function signsInWithTheAddress(): bool
    {
        return $this->string('fortify.username', 'email') === $this->string('fortify.email', 'email');
    }

    /**
     * Whether `fortify.limiters.login` puts a rate limiter of the application's on the sign-in route. Fortify then
     * leaves out the step that asks its own limiter, so the one of the route alone refuses a sign-in.
     */
    public function limitsTheSignInRoute(): bool
    {
        return (bool) $this->config->get('fortify.limiters.login');
    }

    /**
     * What `fortify.limiters.login` holds: the name of a rate limiter, or a number of attempts and minutes such as
     * `5,1`, which names none. Null where it holds no text.
     */
    public function signInLimiter(): ?string
    {
        $name = $this->config->get('fortify.limiters.login');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * `auth.timebox_duration` as a whole number of microseconds, or null where it holds none.
     *
     * An application sets the key in its own `config/auth.php`, usually from `env()`, which hands a
     * number over as text. Laravel's guard and password broker take a string of digits as the number it
     * spells, so it is read as that number here as well.
     */
    private function guardTimeboxAsSet(): ?int
    {
        $value = $this->config->get('auth.timebox_duration');

        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        // Whitespace around the digits is accepted, a line feed at the end included, which `\s*` takes
        // before `$`: the guard's integer parameter reads such a string as the number it spells.
        return is_string($value) && preg_match('/^\s*\d+\s*$/', $value) === 1 ? (int) $value : null;
    }

    private function boolean(string $key, bool $default): bool
    {
        $value = $this->config->get($key);

        return is_bool($value) ? $value : $default;
    }

    private function string(string $key, string $default): string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * The names a failover store lists, or null for a store of another driver or one the configuration does not name.
     *
     * @return list<string>|null
     */
    private function failoverStoresOf(string $name): ?array
    {
        $stores = $this->config->get('cache.stores');
        $store = is_array($stores) ? ($stores[$name] ?? null) : null;

        if (! is_array($store) || ($store['driver'] ?? null) !== 'failover') {
            return null;
        }

        $listed = $store['stores'] ?? null;
        $names = [];

        foreach (is_array($listed) ? $listed : [] as $entry) {
            if (is_string($entry) && $entry !== '') {
                $names[] = $entry;
            }
        }

        return $names;
    }
}
