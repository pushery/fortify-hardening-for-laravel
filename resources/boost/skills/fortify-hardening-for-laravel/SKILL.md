---
name: fortify-hardening-for-laravel
description: >
  Install, configure and apply Fortify Hardening for Laravel, which keeps Laravel Fortify's
  registration, reset-link and password reset routes from revealing whether an email address has
  an account.
license: MIT
metadata:
  author: "PUSHERY"
---

# Fortify Hardening for Laravel

Use this skill when a Laravel application that uses Laravel Fortify installs or integrates the
`pushery/fortify-hardening-for-laravel` package, or when it changes its registration or password
reset. The full reference is at <https://docs.pushery.com/fortify-hardening-for-laravel/>.

## Primary Goal

Every answer on the registration, reset-link and password reset routes reads the same, and takes
the same time, whether the address has an account or not.

## Workflow

### 1. Install

```bash
composer require pushery/fortify-hardening-for-laravel
```

The service provider is registered automatically through package discovery, and Fortify's own
routes answer neutrally from the next request on. Fortify's `registration` and `resetPasswords`
features must be enabled.

### 2. Configure

Every setting has a default, so publishing is optional. The `enabled` switches, the mail budget,
the minimum duration and the store of the password-reset note also read an environment variable; to
change any other setting, publish the configuration file:

```bash
php artisan vendor:publish --tag="fortify-hardening"
php artisan vendor:publish --tag="fortify-hardening-config"
php artisan vendor:publish --tag="fortify-hardening-lang"
```

The first publishes the configuration file and the translations together. Every option in
`config/fortify-hardening.php` is documented inline.

The mail budget counts in the cache store Laravel's rate limiter uses, and the note that holds back
the verification mail of an account created over the budget lives there too. Name a store of its
own in `cache.limiter` that loses neither before its hour: a database store with a table of its
own, the DynamoDB store, or a Redis connection and database no other store uses, with
`maxmemory-policy noeviction` and `appendonly yes`. Leave the default store to the application's
cache, because `cache:clear` and `optimize:clear`, which a deploy often runs, flush it. A Redis
under `noeviction` that has filled up refuses every write instead, so give it the memory one hour
of counts needs.

A completed password reset leaves a note for a minute, so a reset form sent twice by a double click
is answered as the reset it repeats. The note stands in the store
`fortify-hardening.cache.state_store` names, set with `FORTIFY_HARDENING_STATE_STORE`, or in the
default store. Name a store there that `cache:clear` and `optimize:clear` do not reach, with a
table, a Redis database or a directory no other store uses: a second request that finds no note
gets the invalid-token answer, although the password is set.

On a database, file or storage store, or a failover store in front of one, schedule the pruning of
the package's expired keys once a day, in `routes/console.php`, or the entries of past keys stay
for good:

```php
use Illuminate\Support\Facades\Schedule;
use Pushery\FortifyHardening\Support\PruneExpiredCacheKeys;

Schedule::call(PruneExpiredCacheKeys::class)->daily();
```

### 3. Apply the package

- Implement `MustVerifyEmail` on the user model, so a new account receives a mail just as the
  holder of a taken address receives the notice.
- Show `session('status')` on the page behind the route named `login`: a web registration is
  redirected there with the answer as its status.
- If the registration form takes more fields than Fortify's stub, extend
  `Pushery\FortifyHardening\Http\Requests\RegistrationRequest`, add their rules, and name the class
  in `fortify-hardening.registration.request`. Keep the rules the ones the `CreatesNewUsers` action
  checks, keep `Pushery\FortifyHardening\Rules\PlainAddress` on the address, and never add a
  `unique` rule on it.
- If the application queues the verification mail, extend
  `Pushery\FortifyHardening\Notifications\AccountAlreadyExistsNotification` with `ShouldQueue` and
  name it in `fortify-hardening.registration.notification`.
- If the application sends a verification notification of its own, extend
  `Illuminate\Auth\Notifications\VerifyEmail`: over the mail budget the package holds back that class
  and its subclasses, as it holds back the notice.
- If one installation serves several instances, or the application greets people by name, override
  `applicationName()` and `greeting()` in that subclass. Both receive the notifiable.
- If the application holds back an address no account has, such as one an account has just left, throw
  `Pushery\FortifyHardening\Registration\AddressTurnedOutTaken` in the `CreatesNewUsers` action or in
  the closure of the registrar, before the password is hashed, and pass the notification its reader
  needs as `notice`. It goes out in place of the usual notice, which speaks of an existing account.
- If nobody signs in with a password, set
  `fortify-hardening.registration.notice_mentions_password_reset` to `false`, so the
  notice points at the sign-in page alone.
- When users register in a controller of the application's own, call
  `Pushery\FortifyHardening\Registration\Registrar::register()` instead of creating the user there.
  It refuses an address with a character outside ASCII, with `%`, `!` or `@` in its mailbox name or
  with an IP address in brackets as its domain, with a `ValidationException` at the field
  `fortify.email` names, so put `PlainAddress` on the address in the rules of that controller too.
- If people sign in with a username of their own, so that `fortify.username` names another field
  than `fortify.email`, the package leaves Fortify's registration in place. Register from a
  controller of the application's own with the registrar, which looks the address up under
  `fortify.email`, and answer for the username before that, the same way for a free and a taken
  address.
- Key the `login` rate limiter that Fortify's installer writes into
  `app/Providers/FortifyServiceProvider.php` with
  `Pushery\FortifyHardening\Support\LoginThrottleKey::of()`. Laravel keeps the count of that
  limiter under an MD5 of its name and its key, which a guessed address and IP compute. `of()`
  builds the key the package's own `LoginRateLimiter` counts under: the address as the database
  compares it, capitals and small letters alike, and the client, an IPv6 client by its /64, hashed
  with the application key. The package leaves alone what the application's limiter counts by. A
  successful sign-in does not clear the package's count, so a test that signs in after failed attempts
  still finds them counted.
- On Fortify's routes a sign-in and a password reset find the account of `ada@exámple.com` by
  `ada@xn--exmple-qta.com` as well, and the other way round, because browsers send one or the other.
  A failed sign-in counts under both spellings: in the application's limiter where
  `fortify.limiters.login` names one, which the package asks once for each, and in the package's where
  the key is not set. A sign-in that was not counted under both looks for the typed spelling alone. A
  limiter of the application that counts by the address has to read it from the input of the request. A
  further `throttle` in `fortify.middleware` that is stricter has to return a limit for each key
  `LoginThrottleKey::all($request)` gives, and code that lifts a limit has to clear each of them. A
  controller of the application's own that looks an account up by a typed address has to try both.

## Examples

A registration controller of the application's own:

```php
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Pushery\FortifyHardening\Registration\Registrar;

public function store(RegisterRequest $request, Registrar $registrar): RedirectResponse
{
    $registrar->register(
        $request->string('email')->value(),
        $request->string('password')->value(),
        fn (string $hashedPassword): User => User::create([
            'name' => $request->string('name')->value(),
            'email' => $request->string('email')->value(),
            'password' => $hashedPassword,
        ]),
    );

    return redirect()->route('login')
        ->with('status', __('fortify-hardening::messages.registration.accepted'));
}
```

The `login` limiter in `app/Providers/FortifyServiceProvider.php`, keyed as the package keys its own:

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Pushery\FortifyHardening\Support\LoginThrottleKey;

RateLimiter::for('login', function (Request $request) {
    return Limit::perMinute(5)->by(LoginThrottleKey::of($request));
});
```

A test that proves the property for the reset-link route:

```php
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Pushery\FortifyHardening\Testing\AssertsEnumerationSafety;

uses(AssertsEnumerationSafety::class);

it('answers an unknown address like a known one', function () {
    User::factory()->create(['email' => 'known@example.com']);

    $this->assertEnumerationSafe(
        fn (string $email): TestResponse => $this->post('/forgot-password', ['email' => $email]),
        'known@example.com',
        'unknown@example.com',
    );
});
```

## Anti-Patterns

- A `unique` rule on the address in the registration form request: it answers the question the
  package keeps closed. The `CreatesNewUsers` action may keep its own, because it runs only for a
  free address.
- Signing a new user in after registration, or redirecting a new user anywhere else than a taken
  address goes: the difference tells the caller which case it was.
- A message, a status code or a redirect that differs between a free and a taken address,
  including in a custom `RegistrationAccepted` implementation.
- Sending the verification mail through the queue and the notice at once, or the other way round:
  the two answers then take different times.
- Setting `auth.timebox_duration` below the time one password hash, or one registration of a new
  account, takes on the production server: the registration runs inside that minimum, and work past
  it shows in the time of the answer.
- Keeping the mail budget in a store that loses keys before their hour: a Redis whose
  `maxmemory-policy` is anything but `noeviction` or that runs without `appendonly yes`, Memcached,
  or the default store, which `cache:clear` and `optimize:clear` flush. A lost count lets the next
  registration mail the address again within the hour.
- Running a database cache store without the daily `PruneExpiredCacheKeys`: the store deletes an
  expired row only when its key is read again, and the package's keys of past registrations,
  resets and failed sign-ins are never read again.
