# Changelog

All notable changes to `pushery/fortify-hardening-for-laravel` are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

A release carries only the sections that have an entry, in this order: `### ⚠️ Breaking`, `### ✨ Added`, `### 🔧 Changed`, `### ⚡ Performance`, `### 🐛 Fixed`, `### 🔒 Security`, `### 🧹 Deprecated`, `### 🗑️ Removed` and `### 📚 Documentation`.

## [0.16.1] - 2026-12-28

### 🔒 Security

- **A very long address no longer keeps the server busy at the sign-in.** The sign-in works out the second spelling of an address before it counts the attempt, and for a domain of many thousand characters that took seconds, without an account. A domain over 253 characters, the most a host name has, is no longer converted. At the sign-in such an address has the one spelling that was typed, and `PlainAddress`, the rule of the registration, refuses it with the message of the `email` rule where its domain is not in ASCII.
- **`Mailbox::of()` gives every value over 254 bytes the same key.** It reads such a value no further, since that took as long, and no address of a mail can be longer. A long spelling of an address therefore has no mail budget of its own.

## [0.16.0] - 2026-12-25

### ✨ Added

- **A sign-in and a password reset find the account of an address in either spelling of its domain.** `ada@exámple.com` and `ada@xn--exmple-qta.com` name the same inbox, and which of them a form sends is up to the browser: Chrome and Edge send the ASCII form, Firefox what was typed. The reset link, the reset and a sign-in with the address look for both now, and take the other spelling only where the account holds this very address. A refused form comes back with the address as it was typed. A failed sign-in counts under both spellings, so the second one brings no attempts of its own. The limiter an application names in `fortify.limiters.login` is asked once for each and keeps counting by what it counts by, and where the key is not set, the package's limiter counts both. A sign-in that was not counted under both, such as one behind a limiter registered after the boot, looks for the typed spelling alone. Where the column of the accounts cannot write the letters of a domain, such as one in `ascii` on MySQL, an address typed in them is looked up in its ASCII form, in place of an error page. A controller the application binds in place of Fortify's two for the reset stays as it is.
- **`LoginThrottleKey::all()` gives every key a sign-in counts under.** An address that is looked up in two spellings has one for each, and code that lifts a limit clears them all with `RateLimiter::clear()`. `LoginThrottleKey::of()` gives the key of the spelling the request holds, as before.
- **A creator that holds an address back names the mail that goes to it.** An application can treat an address as taken that no account has, such as one an account has just left, by throwing `AddressTurnedOutTaken`. The notice then told its reader that they already have an account. The exception takes a `notice` now, a notification that goes out in place of that one, to the same recipient and within the same budget. Without it the usual notice goes out.

### 🐛 Fixed

- **An address the creator itself finds taken costs the password hash like every other one.** Where two registrations of one new address raced, and the creator's own `unique` rule refused the second, no hash was made for it, and its answer could come sooner than every other one. The registrar makes that hash now, also where a creator throws `AddressTurnedOutTaken`. A creator that throws it after it has hashed the password itself would pay two, so it lets the exception of the unique index through instead.
- **On PostgreSQL a `citext` column with a collation of its own counts the spellings of one address together.** `citext` takes capitals and small letters for one under the collation of the database, whatever collation its column has, and the count of failed sign-ins follows it there now. A column without a collation of its own counts as before.

### 🔒 Security

- **On a MySQL connection set to `utf8` the count of failed sign-ins is the same for an address with an account and one without.** With `'charset' => 'utf8'` and `'collation' => 'utf8_unicode_ci'`, the default of Laravel up to 5.3, the server says now how it compares addresses, as it does on a connection set to `utf8mb4`.
- **Under the `0900_as_cs` collations of MySQL an address counts with the bytes behind it that are no text.** The server finds an account by such a name, and both share one count now.

## [0.15.0] - 2026-12-24

### 🔧 Changed

- **A successful sign-in leaves the count of failed ones as it is.** The count belongs to an address and not to an account, and where a database tells capitals apart, two accounts can share it. It ends a minute after the first failed attempt. A test that signs in after failed attempts still finds them counted. The limiter's `clear()` does nothing now, whoever calls it, and `RateLimiter::clear(LoginThrottleKey::of($request))` lifts a limit.

### 🔒 Security

- **On MySQL from 8.0, on PostgreSQL from 14 and on SQLite the count of failed sign-ins is the same for an address with an account and one without.** `LoginThrottleKey::of()`, and with it the sign-in limiter of the package, counts an attempt under the address as the database compares it, capitals and small letters alike, and looks no account up for that. Spellings that find one account share one count, such as `adá@example.com` and `ada@example.com` under `utf8mb4_unicode_ci`, and so do spellings that differ in case alone. The page on timing lists the few exceptions. On MySQL and PostgreSQL that is one question to the server for each attempt, in place of the lookup. On any other database, MariaDB and SQL Server among them, behind a user provider of the application's own that looks accounts up in its own way, and where the server answers the question with an error, as an older MySQL or PostgreSQL does each time, an attempt counts under the account it finds, as before. Counts that are running when the update is deployed can start again.

## [0.14.0] - 2026-12-24

### ✨ Added

- **The notice names the address of an account that does not hold it in ASCII.** The holder of `ada@exámple.com` who registers again types `ada@xn--exmple-qta.com`, the form the registration asks for, and neither the sign-in nor the password reset finds the account by it. The notice says now how the account writes the address. The line is the new translation `messages.notice.address`, in all seven languages. A notice about an address in ASCII stays as it was, and so does one about an address the mail cannot show as the account holds it, such as `ada@paral·lel.cat` with its middle dot.

### 🐛 Fixed

- **A greeting keeps a mail address in the letters of any script as it was typed.** Where the `greeting()` of a notice named an address such as `ada@exámple.com`, its dot became a look-alike character, and somebody who copied the address got one that does not exist. The package breaks a web address in that text so that no mail program links it, and it took only an address in ASCII for a mail address.

### 🔒 Security

- **A typed value in a mail opens no web page, also where it holds an `@`.** The package sets a name somebody typed, such as the one in the `greeting()` of a notice, as text and breaks a web address in it, so that no mail program links it. That holds now for an address with an `@` behind `www.`, `http:`, `https:` or `ftp:` as well, and for one with characters in it that a browser or a mail program leaves out, such as a soft hyphen or a blank. A mail address in the letters of any script stays as it was typed.

## [0.13.0] - 2026-12-24

### ⚠️ Breaking

- **A registration takes a plain address alone, written in ASCII.** The registrar refuses an address with any other character for everybody, before it hashes the password or looks the address up, with a `ValidationException` at the field `fortify.email` names. The default form request holds the same rule, the new `Pushery\FortifyHardening\Rules\PlainAddress`. Where only the domain is outside ASCII, the message names the address in the form the mailer sends to, such as `ada@xn--exmple-qta.com`, in all seven languages. An address whose mailbox name holds `%`, `!` or `@` and one with an IP address in brackets as its domain are refused as well, with the message of the `email` rule. Accounts that hold such an address already sign in and reset their password as before, and a registration of `ada@xn--exmple-qta.com` finds the account that holds `ada@exámple.com`.

  **Upgrade:** an application whose own form request or controller validates the address adds `new PlainAddress` to its rules, so that the message stands beside those of the other fields. Code that hands addresses to the registrar without a request, such as an import, passes `PlainAddress::inAscii($address)`, which is `null` for an address the registrar takes in no form.

### ✨ Added

- **`PlainAddress::inAscii()` gives the ASCII form of an address.** It writes the domain as the mailer does when it sends. `AssertsEnumerationSafety` reads an address in that form like the one the request sent.

### 🔧 Changed

- **The package requires `symfony/polyfill-intl-idn` itself.** The registration reads a domain such as `xn--exmple-qta.com` with `idn_to_utf8()`, and the polyfill provides that function where PHP's `intl` extension is missing. Laravel installs the polyfill already, by way of `symfony/mime`, so the update brings no new package. `ext-intl` is suggested.

### 🔒 Security

- **On MySQL and MariaDB a registration with an address outside ASCII tells nobody whether the address with the same base letters has an account.** Under `utf8mb4_unicode_ci`, the collation Laravel gives such a connection by default, the database takes `ada@exámple.com` and `ada@example.com` for one address. A registration of the first gets the same refusal and sends no mail, whether the second has an account or not. A registration of the second still finds an account that holds the first already, and the registration guide names the collations that tell the two apart.
- **An address inside a mailbox name gives no inbox a second mail budget.** A mail server can read another address in `ada%example.com@localhost` or `"ada@example.com"@localhost` and send the mail on to it, and an IPv6 address as the domain can be written in many ways. A registration refuses both kinds, so no spelling of an inbox receives mails beside its budget.

## [0.12.2] - 2026-12-23

### 🐛 Fixed

- **A registration that loses the race for an address no longer aborts a transaction on the connection a `database` user provider names.** The registrar creates the account in a savepoint where a transaction is open on the connection of the accounts, and it took the default connection for every user provider but an Eloquent one. On PostgreSQL the failed insert therefore aborted a transaction open on the `connection` of a `database` provider, and every later statement in it failed.

### 🔒 Security

- **The mail budget of the registration counts more spellings of an address as the inbox they reach.** Laravel's `email` rule takes an address whose local part is quoted (`"ada"@example.com`), one with a comment in its domain (`ada@example(x).com`), one with a space before the `@`, and one whose domain the mailer rewrites when it sends, such as a domain in full-width letters. `Support\Mailbox::of()`, the key the budget counts under, gave each of them a count of its own, so one inbox could be sent a mail for every such spelling. They count as the plain address now. Quotes and comments can also hold another address in angle brackets, and where the mailer sends to that one, the mail counts there. The package declares `symfony/mime` in `^7.0 || ^8.0`, whose `Address` class the mailer reads an address with; Laravel 13 already requires it.

- **The registration counts its mails under the address the account holds, and sends the notice there.** A database can find an account under another spelling of its address: with `utf8mb4_unicode_ci`, the collation Laravel gives a MySQL or MariaDB connection by default, `adá@example.com` finds the account of `ada@example.com`. The budget counted the typed address, so the holder was sent another notice for every such spelling. An account without a `notify()` method, such as the `database` user provider finds, was written to at the typed address, which can be somebody else's inbox. So was the holder of an account that another request created while this one was under way; the registration looks that account up now and sends the notice to it. A new account counts under the address it was stored with.

## [0.12.1] - 2026-12-18

### 🔒 Security

- **A two-factor code whose mark a later store of a failover chain holds is refused.** `SecretKeyedTwoFactorProvider` set the mark of a used code with `add()` alone. On a store made of several stores, `add()` writes to the first store that takes the write and asks none behind it, and Laravel's `failover` store also reads only from the first of its stores that answers. A mark that a later store took while the first refused writes, as a full Redis under `noeviction` does, went unseen once the first store took writes again, and the same code was taken a second time while it was still good. The provider now asks every store that may hold the mark before it adds it: each store behind a `failover` store by name, passing over one that fails as the failover store does, and any other store as a whole, so a store of the application's own that reads all of its stores answers for them. On a single store that costs one read, and `add()` still decides between two requests with the same code at the same moment.

### 📚 Documentation

- **The testing page says that `assertEnumerationSafe()` reads `<request-id>` in place of the `meta.request_id` of a JSON:API error**, a new id for every request, so two errors that differ only there count as the same.

## [0.12.0] - 2026-12-14

### ✨ Added

- **The note of a completed password reset can stand in a store of its own.** `fortify-hardening.cache.state_store`, read from `FORTIFY_HARDENING_STATE_STORE`, names the cache store for the note that answers a reset form sent twice as the reset it repeats. A `cache:clear` or `optimize:clear` of the default store leaves that store alone, so a deploy in the minute after a reset no longer turns the second request of a double click into the invalid-token answer. Without the setting the note stays in the default store as before. The daily `PruneExpiredCacheKeys` prunes the store the setting names.

### 🐛 Fixed

- **The footer of the mail notice reads the year from Laravel's clock.** It read PHP's `date()`, so a test that froze the time with `Carbon::setTestNow()` or `travelTo()` still saw the year of the run there, while the rest of the mail showed the frozen time.

- **The pruner of expired keys deletes only the files a file cache store wrote, finds them under a path that holds `[`, `*` or `?`, and no longer stops when another process deleted a file at the same moment.** A file that stays and cannot be read or deleted stops the prune with an error that names the file.

### 🔒 Security

- **A two-factor code is taken once per account: a second account's valid code with the same digits is taken, and a used code is not taken again while it is good.** Before 1.45.0, Fortify marks a used code under the code alone, in the default cache store. Among many accounts, two now and then hold the same six digits within one window, and the second had its valid code refused. Fortify also reads the mark before it sets it, so two requests with the same code at the same moment both signed in, and a store that evicts entries could drop the mark while the code was still good, so the code counted a second time. The package binds `SecretKeyedTwoFactorProvider` in place of Fortify's provider, which marks a used code under a hash of the account's secret and the code, keyed with the application key, in the store `two_factor_codes.store` names. It sets the mark only where none stands, so of two such requests one signs in, and keeps it for as long as the code is good, 90 seconds with the default window of one step. The codes, the window and the check stay Fortify's. `FORTIFY_HARDENING_TWO_FACTOR_CODES=false` keeps Fortify's provider or one of the application's own. The package now declares `pragmarx/google2fa` `^9.0`, the engine the provider asks, which every release of `laravel/fortify` for Laravel 13 already requires in that range.
- **A failed sign-in counts under the account its address belongs to, so a spelling the database compares as equal no longer has five attempts a minute of its own.** Fortify 1.45.0 counts a sign-in under the account the user provider finds for the address (GHSA-j2hx-42rj-gx4f), in the method of its limiter that the package's limiter replaces, so with the package each such spelling kept a count of its own. `LoginThrottleKey::of()`, which the package's limiter and a `login` limiter keyed by it count under, asks the user provider of Fortify's guard for the account as Fortify does, on every release of Fortify, and looks it up once per request. An address without an account, or one whose lookup ends in a database error, counts as the lower-cased address as before. The key stays hashed with the application key, and an IPv6 client still counts by its /64. The counts of addresses that belong to an account start again after the update.

### 📚 Documentation

- **The pruning paragraph names the counts the pruner leaves behind.** The throttle middleware keeps the counts of the `login` limiter that `fortify.limiters.login` puts on the sign-in route under an MD5 of the limiter's name and its key, outside the `fortify-hardening:` prefix, so a database store keeps them after they expire. The installation page says so and shows a scheduled query that deletes the expired rows of the cache table, or the store the limiter can move to instead.
- **The comment on the `enabled` switches and the configuration guide name `(true)` and `(false)`.** Laravel's `env()` reads both as `true` and `false` before the package sees the value, so they switch a section like the plain words.
- **The installation page and the Boost skill name every store the daily pruner reaches.** `PruneExpiredCacheKeys` deletes the expired files of a storage store as it does those of a file store, and in place of a failover store it prunes the stores behind it. The page named only the database and the file store, and the skill only the database store.

## [0.11.1] - 2026-11-30

### 📚 Documentation

- **The pages on timing name Fortify 1.44.0.** From that release Fortify holds the two-factor step and a sign-in through `Fortify::authenticateUsing()` to `auth.timebox_duration` itself, the fix of GHSA-72pr-vgpx-x986. The pages, the config and the docblocks said that Fortify holds the two-factor step to 200 ms and such a sign-in to no minimum. They now say what holds before 1.44.0 and from it on, and that the package holds both steps to the same minimum on every release.
- **The testing page says how many waits a failed sign-in records under `Sleep::fake()`.** Where Laravel or Fortify already holds a step to the minimum, the package's hold around the same step records a second wait under the fake, because no time passes there. From Fortify 1.44.0 on, a failure in the two-factor step or through `Fortify::authenticateUsing()` therefore records two waits of the minimum instead of one. The page shows a test that expects at least one wait of the minimum, which holds on every Fortify release.

## [0.11.0] - 2026-11-26

### 🔧 Changed

- **A switch set to a spelling that says neither on nor off stops the boot.** This holds for `FORTIFY_HARDENING_PASSWORD_RESET_LINK`, `FORTIFY_HARDENING_PASSWORD_RESET`, `FORTIFY_HARDENING_REGISTRATION` and `FORTIFY_HARDENING_HASHED_LOGIN_KEYS`. A value such as `ture` kept the section on. The boot and `config:cache` now stop with an `InvalidArgumentException` that names the variable, the value as written and every spelling for on and off. A missing or empty line and `empty`, `(empty)`, `null` and `(null)` keep the section on, as before.

  **Upgrade:** a host whose `.env` gives one of these variables another spelling corrects it, or deletes the line to keep the section on.

### 🐛 Fixed

- **`LoginThrottleKey::of()` reads a username sent as a list as an empty name.** The `login` limiter its docblock recommends runs before the sign-in is validated, so a `POST /login` with `email[]=…` reached it with a list, and turning the list into text ended the request in an error page. The validation after the limiter now refuses such a request as it refuses an empty name.

## [0.10.0] - 2026-11-25

### ✨ Added

- **`LoginThrottleKey::of()` builds the key the package's sign-in limiter counts under.** It takes the request and returns the lower-cased address and the client, an IPv6 client by its /64, hashed with the application key, so that the `login` limiter of the application's service provider counts as the package's own limiter does.

### 🔒 Security

- **The sign-in limiter counts an IPv6 client by its /64.** Fortify counts failed sign-ins per address and full IP, so a host that holds an IPv6 network had five attempts a minute for one account from every address in it. The package's limiter counts an IPv6 client by its /64, the network a single host is usually given, an IPv4 address as it is, and an IPv4 address in its IPv6 form as the IPv4 address it carries. Counts of IPv6 clients that are running when the release is deployed start again.

  **Upgrade:** a `login` limiter in `app/Providers/FortifyServiceProvider.php` that hashes its key with `LoginThrottleKey::hash()` still counts each IPv6 address on its own. Key it with `LoginThrottleKey::of($request)`, as the timing page shows.

### 📚 Documentation

- **The requirements name the versions the package is tested on.** PHP 8.4.27, 8.5.x and 8.6.x, PostgreSQL 18.7 and MySQL 8.4.13, as the lanes run them, in the README and on the start page of the documentation.

## [0.9.0] - 2026-11-24

### 🔧 Changed

- **`PruneExpiredCacheKeys` clears a file store as well.** Beside the expired rows under `fortify-hardening:` in a database store, it now deletes the expired files of a file store, which names its files by a hash of the key and so cannot tell the package's from the application's; the store already treats each of them as missing. Redis, Memcached and every other store that expires entries itself stay untouched. The call in the schedule stays `Schedule::call(PruneExpiredCacheKeys::class)->daily();`.
- **`PruneExpiredCacheKeys` also prunes behind a `failover` store and a `storage` store.** Both of these Laravel cache drivers leave expired entries behind as a database or a file store does. A failover store writes each entry into the first of its stores that answers, so the command prunes each of its stores once. A storage store lays its files out on a filesystem disk the way a file store does in its directory, and the command deletes the expired files the store named there and leaves every other file on the disk alone.

### 🐛 Fixed

- **`assertEnumerationSafe()` compares two JSON:API errors without the id of their request.** http-api names the id of each request in `meta.request_id` from 0.4.0 on, a new one for every request, so two answers that were the same failed the comparison by that id alone. Each error is compared with a placeholder in its place, and a difference in any other member still fails.

### 📚 Documentation

- **The documentation says that the `octane` store of Laravel Octane is out of the pruner's reach.** The store keeps an expired entry in a table of a fixed number of rows, `octane.cache.rows`, until its key is written again or the server restarts, and the scheduler, where the pruner runs, sees an empty store. Once the table is full, writing a new key fails, so the documentation advises against making `octane` the default cache store of an application that runs this package.
- **The documentation of the sign-in limiter says where a visitor can claim another IP.** Below `laravel/framework` 13.43.0, an application that configures no trusted proxy and whose web server answers any host name takes a header the visitor sends as the mark of a Forge or Vapor proxy (GHSA-559m-v249-7qw2), so each attempt can come from another IP and start a count of its own. The timing page names the framework update, trusted proxies and a web server that answers only the application's host names as the ways to close it.

## [0.8.0] - 2026-11-20

### ✨ Added

- **`LoginThrottleKey::hash()` keys the `login` limiter of the application's service provider with the application key.** Fortify's installer writes a `login` rate limiter into `app/Providers/FortifyServiceProvider.php` that counts failed sign-ins per address and IP a second time, and Laravel keeps that count under an MD5 of the limiter's name, the address and the IP, a value anyone computes again from a guessed address and IP. The package hashed only the key of Fortify's own `LoginRateLimiter`, while the README promised a sign-in count under a key that names nobody. The limiter counts under the same HMAC as the package's own once it returns `Limit::perMinute(5)->by(LoginThrottleKey::hash($throttleKey))`, and the README, the timing page and the Boost skill now say that this limiter is the application's to key.

  **Upgrade:** wrap the key of the `login` limiter in `app/Providers/FortifyServiceProvider.php` in `LoginThrottleKey::hash()`, as the timing page shows. Counts that are running when the change is deployed start again.

- **`PruneExpiredCacheKeys` deletes the package's expired keys from a database cache store.** A database store deletes the row of an expired key only when that key is read again, and nothing in Laravel prunes its table, so the note of every completed password reset, the count of every inbox that registered once and the sign-in count of every address and IP that never tried again stayed in the table for good. Scheduled once a day with `Schedule::call(PruneExpiredCacheKeys::class)->daily()`, it deletes the rows of the package's expired keys from the default store and from the store in `cache.limiter`, a thousand to a statement, and does nothing on any other store. The installation page and the Boost skill show the schedule line.

### 🔧 Changed

- **Packagist lists the package under what it prevents.** Its keywords were `laravel`, `fortify` and `hardening`, so a search for account enumeration or user enumeration did not find it. They now name `account-enumeration`, `user-enumeration`, `email-enumeration`, `password-reset`, `forgot-password` and `timing-attacks` among others, and the description names account enumeration.
- **Where people sign in with a username of their own, Fortify's registration stays in place.** With `fortify.username` naming another field than `fortify.email`, the package's controller looked the account up under the username and passed on every other refusal of the `CreatesNewUsers` action, so a taken address with a free username was answered with "The email has already been taken." and a free address with the neutral answer. A registration that takes a username cannot answer neutrally on its own: a taken username has to be refused for the person to choose another, and the controller would reach that refusal only for a free address. The package now puts its controller on Fortify's route only where `fortify.username` and `fortify.email` name the same field, as in Fortify's own configuration, and the registration and limits pages say what an application with usernames can do instead.

  **Upgrade:** with a username of its own, the registration on Fortify's route answers as Fortify does: a taken address or username is refused with the errors of the `CreatesNewUsers` action, and a new account is signed in. An application that keeps the address closed there registers from a controller of its own with the registrar, as the registration page shows.

### 🐛 Fixed

- **The notice to a holder whose address was used says what to do in two paragraphs, one per case.** The sentence for the holder who tried and the one for everybody else ran on as one paragraph, so its last word could stand alone on a line. The second one is the new line `not_you`, in every language of the package.

  **Upgrade:** a `messages.php` published before this release still ends `next` and `next_without_password` with the second sentence, and the mail then says it twice; take it out of both lines.
- **The registrar finds an address where Fortify's password reset finds it.** `Registrar::register()` and `registerHashingInside()` looked the account up under `fortify.username`, so with a username of its own they looked for the address among the usernames, never found its account and handed a taken address to the code that creates accounts. They now look it up under `fortify.email`. Where both name the same field, nothing changes.

- **The notice to the holder of a taken address loads no image from elsewhere in an application named Laravel either.** Laravel's mail header shows Laravel's logo from laravel.com in place of an application name that reads exactly `Laravel`, the `APP_NAME` a new Laravel application starts with, so the notice, which promises no remote image, font or pixel, loaded one there. Under that name it now renders through a template of the package, `fortify-hardening::mail.notice`, whose header shows the name as text. Every other name keeps Laravel's notification template, and with it what the application published of it.

- **A registration that loses the race for a new address leaves a transaction of the application's usable on PostgreSQL.** The registrar created the account without a savepoint, so where the application had a transaction open, the insert that failed at the unique index aborted it: under the database cache store the mail budget then failed with a `QueryException`, and under any other store `register()` returned with the transaction still aborted for whatever came next. The registrar now creates the account in a savepoint wherever a transaction is open on the connection the accounts live on, as Laravel's `createOrFirst()` does, and the registration page says that both calls may run inside a transaction. MySQL and SQLite take back the failed statement alone and behave as before.

### 🔒 Security

- **The note of a completed password reset is kept under a keyed hash.** Its cache key was an unkeyed SHA-256 of the session id and the address. A session kept in Redis, Memcached or DynamoDB stands in the cache under its id, among the keys an error tracker or a store's monitor records, so whoever read those keys could test a guessed address against every session. The key is now an HMAC under the application key, as the keys of the mail budget and the sign-in limiter already were.

  **Upgrade:** nothing to do. A note lives for a minute, so at most a reset form sent twice across the deploy is answered as a used link.

- **A registration is held to the minimum duration, a free address and a taken one alike.** Both outcomes paid the same password hash, and nothing else of their time was equal: a free address also runs the `CreatesNewUsers` action, with its query, its insert and whatever it creates beside the account, and the application's `Registered` listeners, so one request with a free address told it apart by its time. The registrar now runs both outcomes inside Laravel's timebox, held to `auth.timebox_duration`, the minimum the guard holds a failed sign-in to and one second with the package, and neither returns early. A controller of the application's own that calls the registrar is held the same way.

  **Upgrade:** a registration takes at least that minimum now. Work that runs past it, such as mail sent through a slow transport while the request waits, still shows.

- **Over the mail budget, the verification mail of a new account stays back as well.** The budget counts the inbox, so `name+1@…`, `name+2@…` and the address itself share it, and over it the notice to the holder of a taken address was held back while the verification mail of a new account always went out. One inbox could be filled through new spellings, an account and a mail for each, and once another spelling had spent the budget, a free address still mailed and a taken one did not, which the time of the answer showed. The registrar now notes the new account when the budget is spent, and a listener on `NotificationSending` stops its verification mail, Laravel's `VerifyEmail` or a subclass of it, in the request or in the queue worker that sends it. `Registered` still goes out, and only the first verification mail is held, so a link asked for again goes out.

  **Upgrade:** a verification notification of the application's own that does not extend `VerifyEmail` is not recognized and still goes out over the budget; extending `VerifyEmail` brings it under the budget.

- **A fraction in `FORTIFY_HARDENING_TIMEBOX_MICROSECONDS` no longer switches the minimum duration off.** The config tested the value for a number and then cast it, and `0.5`, `.5` and `0.9` are numbers the cast makes `0`, the value that leaves Laravel's own minimum in place: a failed sign-in and the password routes fell back to Laravel's 200 milliseconds, shorter than one bcrypt hash, and the package no longer held the two-factor step. The value is read as a whole number now, so a fraction, a negative number or a typo lands on the default of one second, and only `0` itself switches the minimum off.

  **Upgrade:** a published `config/fortify-hardening.php` keeps the old reading until the expression of `timebox.microseconds` is replaced with `is_string($timebox = env('FORTIFY_HARDENING_TIMEBOX_MICROSECONDS')) && preg_match('/^\s*\d+\s*$/', $timebox) === 1 ? (int) $timebox : 1_000_000`.

- **A minimum duration the application reads from `env()` stays in force.** An application sets `auth.timebox_duration` in its own `config/auth.php`, usually from `env()`, which hands a number over as text, and Laravel's guard and password broker take the text as the number it spells. The package counted only an integer as set: it replaced such a value with its own minimum of one second, so an application that asked for two seconds got one, and with the package's minimum switched off, a registration was held to Laravel's 200 milliseconds instead of the application's minimum. A whole number counts as set now, written as a number or as text, for the provider, the two-factor step and the registration alike; a negative number or other text holds no duration and is treated as an unset key.

- **A refused password reset reads no account unless its session just reset that address.** To tell a reset form sent twice from any other refused reset, the answer looked the address of the form up, and for an address with an account it also read the account and a note in the cache. The answer comes after the broker's minimum duration has ended, so an address with an account was answered later than one without, by a cache read that is one more query under the database cache store. The note is now kept under the session and the address of the form and read first: a session that has not just reset that address reads one cache entry and no account, whether the address has one or not.

  **Upgrade:** nothing to do. A note lives for a minute, so at most a reset form sent twice across the deploy is answered as a used link.

- **A failed sign-in through `Fortify::authenticateUsing()` is held to the minimum duration.** With a callback set there, Fortify's `AttemptToAuthenticate` signs in through the callback and never through the guard, whose timebox is the only one Laravel holds a sign-in to. A callback that looks the user up and checks the password, as Fortify's documentation writes it, paid a password hash for an address with an account and none for one without, so with the two-factor feature off the time of a failed sign-in told the two apart. The package now holds that step to `auth.timebox_duration`, as it holds the two-factor step, also in a login pipeline of the application's own that names the class. A sign-in that goes through still returns at once.

  **Upgrade:** nothing to do. A failed sign-in through the callback now takes the minimum duration, one second unless the application sets its own.

### 📚 Documentation

- **The README says what the engine suites prove, and no more.** It concluded from the runs on PostgreSQL and MySQL 8.4 that the package runs on Laravel Cloud without further setup, while a run against a database server in the test lane is no run on the serverless Postgres of Laravel Cloud. The requirements name the two engines as the ones Laravel Cloud runs, the fact the sentence stood on, and leave the conclusion out.
- **The code examples import every class they name.** The controller example on the registration page, in the README and in the Boost skill typed `RegisterRequest` without importing it, the README's also `RedirectResponse`, and the test examples called `User::factory()` without `use App\Models\User;`. Pasted into a file with a namespace, PHP looked for each class in that namespace and stopped with `Class not found`.
- **The README's example of an application's own mail count keys its hash with the application key.** It hashed the address with a plain SHA-256, which anyone who reads cache keys can match against a guessed address. The README and the registration page now show `hash_hmac()` under `app.key` and say why.
- **The registration page names what the store of the mail budget has to survive.** The count lives only in a cache store, and a count the store loses before its hour is a budget that starts again, so the next registration mails the address once more. The page recommended Redis, Memcached, DynamoDB and the database store without a word on that. It now names the three ways a store loses a count, eviction under memory pressure (Redis under any `maxmemory-policy` but `noeviction`, Memcached without `-M`), a flush by `cache:clear` or `optimize:clear`, and a restart without persistence, and the store that keeps one; the limits page names the same.
- **The installation page says which settings read an environment variable.** It promised one for every setting, so publishing the configuration file looked optional for any change, while the form request, the two routes and everything about the notice change only in a published file. The page and the Boost skill now name the `enabled` switches, the mail budget and the minimum duration as the settings that read one. The page also credited the message after a password reset to Fortify's sign-in views, which Fortify does not ship; it now names the redirect of Fortify's own response, which flashes the message as `status` on the way to the `login` route.
- **The pages name every key of the package a store can lose before its time, and the stores that keep them.** The registration and limits pages named what the store of the mail budget has to survive for its count alone, while the note that holds back the verification mail of an account created over the budget lives in the same store, and a lost note lets that mail go out. Both pages name the note now, recommend a store of its own in `cache.limiter` that no `cache:clear` of the default store reaches, leave Memcached out, and say that a Redis under `noeviction` that has filled up refuses every write. The password reset page says that a store which loses the note of a completed reset answers a form sent twice with the invalid-token answer, and the Boost skill names the store and what to avoid.

## [0.7.0] - 2026-11-11

### 🔧 Changed

- **The four switches read their rule from the package, so a fix to it reaches a published config.** `config/fortify-hardening.php` spelled out which values switch a hardening off, and a host that published the file kept that rule as it was on the day it published it. The fix of 0.6.1 for an empty `.env` line reached no such copy, and there an empty line kept switching a hardening off. The switches call `EnvSwitch::read(env('…'), true)` now, and the rule ships in `src/Support/EnvSwitch.php`: `false`, `0`, `no` and `off` switch a hardening off, trimmed and in any case, and anything else keeps it on. **Upgrade:** in a published copy, replace the expression of each of the four once with its call and import the class: `password_reset_link.enabled` with `EnvSwitch::read(env('FORTIFY_HARDENING_PASSWORD_RESET_LINK'), true)`, `password_reset.enabled` with `EnvSwitch::read(env('FORTIFY_HARDENING_PASSWORD_RESET'), true)`, `registration.enabled` with `EnvSwitch::read(env('FORTIFY_HARDENING_REGISTRATION'), true)`, `hashed_login_keys.enabled` with `EnvSwitch::read(env('FORTIFY_HARDENING_HASHED_LOGIN_KEYS'), true)`, and `use Pushery\FortifyHardening\Support\EnvSwitch;` at the top.

## [0.6.1] - 2026-11-09

### 🐛 Fixed

- **`assertEnumerationSafe()` compares a JSON error the way production sends it.** Laravel's debug rendering adds `exception`, `file`, `line` and `trace` to the body, and two requests that both name nothing often fail on different paths through the code, so a suite running with `APP_DEBUG=true` failed on a stack trace. A body that carries `exception` and `trace` is now compared without those four. A field of that name in any other body stays in the comparison.
- **An e-mail address in a typed greeting keeps its characters in the mail about a taken address.** The mail sets a typed greeting as text, and it wrote the dot of a domain with a look-alike character so that no mail program would link it. An e-mail address in the greeting came out with that look-alike too, so a mail program did not offer it as an address and a copy of it was not the address that was typed. An address now stays as typed; a web address is still broken as before.

### 🔒 Security

- **An empty line in the `.env` keeps a hardening on.** `env()` reads `FORTIFY_HARDENING_REGISTRATION=` as an empty string, and each of the four `enabled` switches counted it as off, so a line left empty by copying a template dropped the protection of the registration, the reset link, the reset or the login keys, while a missing line kept it. Only `false`, `0`, `no` and `off` switch a section off now.
- **The password of a registration stays out of the trace of a failure.** `Registrar::register()` and `registerHashingInside()` mark it with `#[\SensitiveParameter]`, so a failure while the address is looked up or the account is created carries a placeholder in its place. A server with `zend.exception_ignore_args` off, as `php.ini-development` sets it, kept the password in the trace, where an error tracker reads the arguments of every frame.

### 📚 Documentation

- **The notice to the holder of a taken address is shown on the registration page.** The image is rendered from the package itself, nothing in it drawn by hand.

## [0.6.0] - 2026-11-08

### 🔒 Security

- **A greeting somebody typed reaches the mail about a taken address as text.** The mail is Markdown, and a name a subclass put into its greeting, such as `[Reset your password](https://…)`, arrived as a real link. A greeting `greeting()` returns as a string is now set as text: its Markdown stays characters, and a web address in it is written so that a mail program does not link it. `greeting()` may also return an `Htmlable`, which is set as it is.

  **Upgrade:** a greeting that used Markdown on purpose now shows its characters. A greeting returned as an `Htmlable` is set as it is, so one built as Markdown keeps its formatting, and what it takes from the user is then the application's to escape.

## [0.5.2] - 2026-11-03

The mail budget of the registration form keeps its count under a keyed hash of the inbox, and a reset form sent twice is recognized for an account that resets under another value than its address.

### 🐛 Fixed

- **A reset form sent twice is recognized for an account that resets under another value than its address.** The completed reset was noted under `getEmailForPasswordReset()` and looked up under the address of the form, so in an application whose accounts reset under another value, such as `<scope>:<address>` for the account of each shop, the second click was still answered as a used link. The repeat now looks the account up first and reads the note under the value that account resets under. A form with another password in the same session stays refused.

### 🔒 Security

- **The mail budget of the registration form keeps its count under a keyed hash of the inbox.** Its cache key was an unkeyed SHA-256 of the address, which anyone who reads cache keys, in an error tracker or a store's monitor, could match against a guessed address. It is now an HMAC under the application key, as the login limiter's key already was.

  **Upgrade:** nothing to do. The counts of the running hour start again after the deploy.

## [0.5.1] - 2026-10-26

A registration refuses an address with a line break on every Laravel 13, a reset form sent twice is recognized behind a broker of the application's as well, and the mail budget counts an address with a no-break space at its edge as that address.

### 🐛 Fixed

- **A reset form sent twice is answered as the reset it repeats behind a broker of the application's as well.** The check that recognizes the repeat asked the broker for the account only when it was Laravel's own broker class, so a broker that implements the contract and hands the reset on to Laravel's, the usual way to send the reset mail from the queue, answered every second click as a used link. The account now comes from the broker where it can say, and from the user provider the broker's configuration names where it cannot, which is where Laravel's broker looks it up.
- **`Support\Mailbox::of()` drops a no-break space at either end of an address.** It trimmed only ASCII whitespace, so an address copied with a no-break space or an em space at its edge was counted under a key of its own and received a mail budget of its own. Whitespace of every kind is dropped at both ends now, and such a spelling shares the budget of the address.
- **A registration that sends the address as a list is refused at the field.** With `fortify.lowercase_usernames` on, the address was written in lower case before the form request ran, and a list there ended in a server error. Only text is written in lower case now; anything else reaches the form request, whose `string` rule refuses it at the field.

### 🔒 Security

- **A registration refuses an address with a carriage return or a line feed on every Laravel 13.** Laravel's `email` rule lets both characters through before 13.10.0 (GHSA-5vg9-5847-vvmq), and the address goes into the headers of the mails a registration sends. The form request refuses them with a rule of its own now, so a Laravel 13 below 13.10.0 is covered as well.

## [0.5.0] - 2026-10-25

The mail budget of the registration form counts the spellings of a Gmail address as one inbox, the rule it counts under is public as `Support\Mailbox::of()`, and a reset form sent twice is answered as the reset it repeats.

### ✨ Added

- **`Support\Mailbox::of()` names the inbox an address reaches, the key the mail budget of the registration counts under.** An application that counts mails of its own per address can count them under the same key instead of keeping a copy of the rule. The key is for counting and is no identity: an account keeps its address as it was typed.

### 🐛 Fixed

- **A reset form sent twice is answered as the reset it repeats.** A double click sent the reset form twice, the first request set the password and used the token up, and the second was answered as a reset with an invalid token, although the new password already held. The second request now receives the answer of a reset that went through where it repeats one the same session completed within the last minute: the same address, a password its confirmation agrees with, and the password the account now holds. Every other refused reset keeps the invalid-token answer.

### 🔒 Security

- **The mail budget of the registration counts the spellings of a Gmail address as one inbox.** Gmail ignores the dots in the local part and delivers `googlemail.com` to the same inbox as `gmail.com`, and the budget counted each such spelling on a budget of its own. A local part of eleven characters has 1,024 spellings with dots, twice over with the second domain, and each received the hour's mail. These spellings now share one budget. Under any other domain a dot stays, since there it can name another inbox.

  **Upgrade:** nothing to do. A count kept under a dotted spelling before the update runs out within its hour.

## [0.4.1] - 2026-10-24

The mail budget of the registration form counts per mailbox, so the `+tag` spellings of one address, which most providers deliver to the same inbox, share one hour's budget instead of each getting its own.

### 🔒 Security

- **The mail budget of the registration form counts per mailbox, not per spelling.** It keyed its count with the address as it arrived, so `name+a@example.com` and `name+b@example.com`, which most providers deliver to the inbox of `name@example.com`, had a budget each, and since every spelling registers as a new address, one inbox could receive a verification mail for every variant. The count now ignores case, surrounding whitespace and a `+tag` in the local part; a dot in the local part still makes another address.

  **Upgrade:** nothing to do. A count kept under a spelling before the update runs out within its hour.

## [0.4.0] - 2026-10-21

A regional locale reads the package's catalog of its language, so an application running `pt-BR` or `pt-PT` sends the notice to the holder of a taken address in Portuguese, and the timing page says from which release Fortify holds a failed two-factor sign-in itself.

### ✨ Added

- **A regional locale reads the package's catalog of its language.** The catalogs ship per language, and Laravel's translator asks for the given locale and then for `app.fallback_locale`, so an application running `pt-BR` or `pt-PT` sent the notice to the holder of a taken address and the answer to a registration in the fallback language. The package now wraps the translation loader so that a regional locale of the `fortify-hardening` namespace reads its language, `pt-BR` from `pt` and `en-GB` from `en`, a region nobody listed included. A catalog published for the region under `lang/vendor/fortify-hardening/` wins over the language key by key. Every other namespace keeps Laravel's lookup.

### 📚 Documentation

- **The timing page and the configuration say when Fortify's own two-factor wait applies.** Fortify holds a failed sign-in in its two-factor step to 200 ms from release 1.40 on, and earlier releases do not hold it at all, while the package allows `laravel/fortify` from 1.0. The package's minimum applies in both cases.

## [0.3.0] - 2026-10-17

The notice to the holder of a taken address names the application and can greet the holder, it stops suggesting a password reset to an application without passwords, and `assertEnumerationSafe()` passes a Livewire form that answers a known and an unknown identity alike.

### ✨ Added

- **The notice to the holder of a taken address names the application, and a host can greet the holder.** The subject says where somebody tried to register, from `app.name`. A subclass named in `fortify-hardening.registration.notification` can return another name from `applicationName()`, such as the instance where one installation serves several, and a greeting from `greeting()`; both receive the notifiable. A published translation of the subject places the name with `:app`.
- **The notice no longer suggests a password reset to an application without passwords.** With `fortify-hardening.registration.notice_mentions_password_reset` set to `false`, its last line points at the sign-in page alone, in all seven languages.

### 🐛 Fixed

- **`assertEnumerationSafe()` passes a Livewire form that answers a known and an unknown identity alike.** It compared a JSON body byte for byte, and a Livewire update response is never the same twice: the component id is drawn at random, the snapshot carries a checksum, and the response repeats the address that was typed. The fingerprint now reads each snapshot as data without its checksum, writes `<component-id>` for the ids Livewire drew, and writes `<identity>` wherever the response repeats the identity that was sent, in the status line, the errors and the redirect as well. A field that tells the two apart still fails the assertion.

## [0.2.0] - 2026-10-16

Fortify's sign-in limiter counts under a hashed key, so neither the cache store nor an error tracker that records cache calls holds an address or a client IP any more.

### 🔒 Security

- **Fortify's sign-in limiter counts under a key that names nobody.** Fortify keys its count of failed sign-ins with the lower-cased address and the client IP as they are, so both stood in the cache store and in what an error tracker records for cache calls. The package now binds a `LoginRateLimiter` that counts under the same pair hashed with the application key; the count, the limit of five a minute and the wait stay Fortify's. Counts running at the deploy start again. `FORTIFY_HARDENING_HASHED_LOGIN_KEYS=false` switches it off.

## [0.1.1] - 2026-10-15

A security release for applications that use Fortify's two-factor feature, together with a fix for the lock of the mail budget.

### 🐛 Fixed

- **The mail budget locks an address in the store it counts in.** The count lives in the store Laravel's rate limiter uses, `cache.limiter`, and the lock was taken in the default store. It is taken beside the count now, and in the default store only where the limiter's store cannot lock, so an application with a limiter store of its own, one per tenant for instance, keeps both together.

### 🔒 Security

- **A failed sign-in through Fortify's two-factor step waits the full minimum.** With Fortify's two-factor feature on, Fortify checks the password in a step of its own before the guard does, and it held a failure there to a fixed 200 ms, less than the hash an existing account costs, so an address with an account still answered later than one without. The package holds that step to `auth.timebox_duration`, the minimum the guard reads, whether the step is Fortify's or one the application binds with `Fortify::redirectUserForTwoFactorAuthenticationUsing()`.

## [0.1.0] - 2026-10-13

The first release. The package stops Laravel Fortify from revealing whether an account exists for an address: registration and password reset answer a taken address and a free one alike and in the same time, and the holder of a taken address is told by mail instead of getting a second account.

### ✨ Added

- **Neutral registration on Fortify's route.** A taken address and a free one get the same answer, a redirect to the sign-in page with "check your inbox", or `202 Accepted` for JSON, and nobody is signed in. A free address is created by the application's `CreatesNewUsers` action, a taken one gets no second account, and a race for one new address ends like a taken address.
- **Notice to the holder of a taken address** (`AccountAlreadyExistsNotification`), in German, English, Spanish, French, Italian, Dutch and Portuguese, with a mail budget per address and hour that the verification mail of a new account counts against as well.
- **Neutral password reset.** A reset-link request for an unknown address, or for one that asked a moment ago, is answered like a link that was sent, and a failed reset reads like a wrong token whether the address has an account or not.
- **Equal timing.** A taken address pays the same password hash a new account costs, and a failed sign-in, a reset-link request and a failed reset are held to one second through `auth.timebox_duration`, unless the application sets its own.
- **`Registrar`** for applications that register users in a controller of their own, and the `RegistrationAccepted` contract for an answer of their own.
- **`AssertsEnumerationSafety`**, the assertion the package proves itself with, for an application's own suite.
- **Switches that read what a host writes.** Each section is switched off with `false`, `0`, `no`, `off` or an empty value, in any case and with spaces around it, and any other value keeps it on.

[Unreleased]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.16.1...HEAD
[0.16.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.14.0...v0.15.0
[0.14.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.13.0...v0.14.0
[0.13.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.12.2...v0.13.0
[0.12.2]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.12.1...v0.12.2
[0.12.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.11.1...v0.12.0
[0.11.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.6.1...v0.7.0
[0.6.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.5.2...v0.6.0
[0.5.2]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.4.1...v0.5.0
[0.4.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/pushery/fortify-hardening-for-laravel/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/pushery/fortify-hardening-for-laravel/releases/tag/v0.1.0
