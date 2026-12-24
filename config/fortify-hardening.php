<?php

declare(strict_types=1);

use Pushery\FortifyHardening\Http\Requests\RegistrationRequest;
use Pushery\FortifyHardening\Notifications\AccountAlreadyExistsNotification;
use Pushery\FortifyHardening\Support\EnvSwitch;

return [

    /*
    |--------------------------------------------------------------------------
    | Fortify Hardening for Laravel
    |--------------------------------------------------------------------------
    |
    | Laravel Fortify tells a caller, at three places, whether an email address
    | has an account: the registration form, the password reset link and the
    | password reset itself. Each section below closes one of them and can be
    | switched off on its own, and the last one closes the difference in time.
    | Published to config/fortify-hardening.php with
    | `php artisan vendor:publish --tag=fortify-hardening-config`.
    |
    | A section is switched off with `false`, `(false)`, `0`, `no` or `off` and
    | kept on with `true`, `(true)`, `1`, `yes` or `on`, in any case and with
    | spaces around it. A variable that is not set or set to nothing, as copying
    | a template of a .env leaves one, keeps it on, and so do `empty`, `(empty)`,
    | `null` and `(null)`. Any other value stops the boot with an error that
    | names the variable.
    |
    | Read environment values with env() HERE and nowhere else. Outside a config
    | file env() returns null the moment the host app caches its config, so the
    | value silently collapses to its default in production and nowhere else.
    |
    */

    /*
    | The reset-link request answers an unknown address, and an address that
    | asked too recently, exactly as it answers a link that was sent.
    */
    'password_reset_link' => [
        'enabled' => EnvSwitch::read(env('FORTIFY_HARDENING_PASSWORD_RESET_LINK'), true, 'FORTIFY_HARDENING_PASSWORD_RESET_LINK'),
    ],

    /*
    | The password reset answers an unknown address exactly as it answers a
    | known address whose token is wrong or expired.
    */
    'password_reset' => [
        'enabled' => EnvSwitch::read(env('FORTIFY_HARDENING_PASSWORD_RESET'), true, 'FORTIFY_HARDENING_PASSWORD_RESET'),
    ],

    /*
    | The registration answers a free address and a taken one the same way and
    | signs nobody in. A taken address gets no second account, and its holder
    | gets the notice below instead.
    */
    'registration' => [
        'enabled' => EnvSwitch::read(env('FORTIFY_HARDENING_REGISTRATION'), true, 'FORTIFY_HARDENING_REGISTRATION'),

        // The form request that validates a registration before the address is
        // looked up. It must not carry a `unique` rule on the address, and its
        // rules should be the ones your CreatesNewUsers action checks.
        'request' => RegistrationRequest::class,

        // Where the neutral answer redirects a web request to, or the application's
        // root when no route of that name exists.
        'redirect_route' => 'login',

        // Where the notice to the holder of a taken address links to. When no
        // route of that name exists, the notice links to the application's root.
        'sign_in_route' => 'login',

        // The notice the holder of a taken address receives, and its channels.
        'notification' => AccountAlreadyExistsNotification::class,
        'notice_channels' => ['mail'],

        // Whether the notice's last line says that a forgotten password can be
        // reset. An application that signs nobody in with a password sets this to
        // false, and the line points at the sign-in page alone.
        'notice_mentions_password_reset' => true,

        // How many mails the registration form may send to one mailbox within
        // an hour, the verification link of a new account included: over it,
        // neither the notice nor the verification link goes out. Spellings
        // that reach the same inbox share it: case, surrounding whitespace, a
        // `+tag` in the local part and, for Gmail, the dots in the local part and
        // the domain `googlemail.com` do not make another address. Read typed
        // and held to a floor of 1: a value no ceiling can use, such as `abc`,
        // `0` or `-3`, lands on the default rather than on no ceiling at all.
        'max_mails_per_hour' => is_numeric($maxMailsPerHour = env('FORTIFY_HARDENING_MAX_MAILS_PER_HOUR')) && (int) $maxMailsPerHour >= 1
            ? (int) $maxMailsPerHour
            : 1,
    ],

    /*
    | Laravel holds a failed sign-in, a reset-link request and a failed password
    | reset to a minimum duration, `auth.timebox_duration`, so that an address
    | without an account cannot answer sooner than one with an account. Its
    | default of 200 ms is shorter than the bcrypt hash an existing account
    | costs at Laravel's 12 rounds, so the difference still shows. The package
    | raises the minimum to the value below, in microseconds, unless your
    | application sets `auth.timebox_duration` itself, and holds a registration
    | to it as well, a free address and a taken one alike. With Fortify's
    | two-factor feature on, Fortify checks the password in a step of its own
    | first and holds a failure there to 200 ms from Fortify 1.40 to 1.43, not
    | at all before, and to `auth.timebox_duration` from 1.44.0 on; the package
    | holds that step to the same minimum on every release. A successful
    | sign-in or reset still returns at once. `0` leaves Laravel's default in
    | place. Only a whole number is read: a value such as `abc`, `0.5`, `.5` or
    | `-3` lands on the default, since a cast would make `0` of the fractions
    | and a typo would then switch the minimum off.
    */
    'timebox' => [
        'microseconds' => is_string($timebox = env('FORTIFY_HARDENING_TIMEBOX_MICROSECONDS')) && preg_match('/^\s*\d+\s*$/D', $timebox) === 1
            ? (int) $timebox
            : 1_000_000,
    ],

    /*
    | Fortify counts failed sign-ins under the address and the client IP as
    | they are, so both stand in the cache key, in the cache store and in what
    | an error tracker records about cache calls. The package counts under the
    | address as the database compares it and the client, hashed with the
    | application key, so the key names nobody. The limit stays Fortify's, and a
    | successful sign-in does not clear the count. Counts that run when you
    | switch it on or off start again.
    */
    'hashed_login_keys' => [
        'enabled' => EnvSwitch::read(env('FORTIFY_HARDENING_HASHED_LOGIN_KEYS'), true, 'FORTIFY_HARDENING_HASHED_LOGIN_KEYS'),
    ],

    /*
    | Fortify marks a used two-factor code in the default cache store, before
    | 1.45.0 under the code alone, so a second account that enters the same six
    | digits within the window has its valid code refused. It reads the mark
    | before it sets it, and a store that evicts can drop the mark early, so a
    | code is taken twice. The package marks a used code under a hash of the
    | account's secret and the code, keyed with the application key, in the
    | store named below, or the default store for null. It sets the mark only
    | where none stands and keeps it for as long as the code is good. A store
    | that keeps its entries until they expire, such as a database or a Redis
    | without eviction, keeps every mark that long. Switch it off to keep
    | Fortify's provider or one of your own.
    */
    'two_factor_codes' => [
        'enabled' => EnvSwitch::read(env('FORTIFY_HARDENING_TWO_FACTOR_CODES'), true, 'FORTIFY_HARDENING_TWO_FACTOR_CODES'),
        'store' => null,
    ],

    /*
    | A completed password reset leaves a note for a minute, so the reset
    | form sent twice by a double click is answered as the reset it repeats.
    | `state_store` names the cache store the note stands in, or the default
    | store for null or an empty name. `cache:clear` and `optimize:clear`,
    | which a deploy often runs, flush the default store, and a second request
    | that finds no note gets the invalid-token answer although the password
    | is set. Name a store that keeps its entries, with a table, a Redis
    | database or a directory no other store uses, since a flush empties
    | whatever a store shares.
    */
    'cache' => [
        'state_store' => env('FORTIFY_HARDENING_STATE_STORE'),
    ],

];
