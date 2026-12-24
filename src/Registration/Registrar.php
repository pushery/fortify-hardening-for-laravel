<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Registration;

use Closure;
use Illuminate\Auth\AuthManager;
use Illuminate\Auth\DatabaseUserProvider;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Pushery\FortifyHardening\Rules\PlainAddress;
use Pushery\FortifyHardening\Support\AddressBudget;
use Pushery\FortifyHardening\Support\Settings;
use SensitiveParameter;
use Stringable;

/**
 * Registers an address without telling the caller whether it was free.
 *
 * A new address gets its account and the `Registered` event, as Fortify would give it. A taken
 * address gets no second account, and its holder is told that somebody tried. Two requests that race
 * for one new address end the same way: the one that loses is treated as a taken address. Nobody is
 * signed in, because a session for the new account is exactly what a taken address could not get,
 * and the difference would answer the question the rest of the flow keeps closed.
 *
 * An address {@see PlainAddress} does not take is refused for everybody before any of this, because a database can take
 * it for the address of somebody else, or because one inbox can be reached by many spellings of it.
 *
 * Both outcomes cost the same password hash. Creating an account hashes its password and finding
 * one does not, so without that a free address would take a whole bcrypt hash longer to answer than
 * a taken one, about a quarter of a second at bcrypt's default cost of 12 rounds, and one request
 * would tell them apart.
 *
 * A free address costs more than its hash all the same: the creator queries and inserts, and may
 * create more than the account, and the application's `Registered` listeners run for it alone. So
 * both outcomes also run inside one timebox, held to the minimum the guard holds a failed sign-in to,
 * `auth.timebox_duration`, and neither returns early. Work that runs past that minimum shows again.
 */
final readonly class Registrar
{
    public function __construct(
        private Hasher $hasher,
        private Dispatcher $events,
        private AddressBudget $budget,
        private AuthManager $auth,
        private Container $container,
        private Settings $settings,
    ) {}

    /**
     * Register an address whose account is created from a hashed password.
     *
     * The password is hashed once, before the address is looked up, and the hash is what $create
     * receives, so a free address and a taken one pay the same hash. Store it as it is: a model with
     * the `hashed` cast leaves an existing hash alone. The password is marked as sensitive, so the trace
     * of a failure in the lookup or in $create holds a placeholder in its place, even on a server that
     * keeps the arguments of a trace.
     *
     * @param  Closure(string): Authenticatable  $create  creates the account from the hashed password
     *
     * @throws ValidationException at the field `fortify.email` names, for an address {@see PlainAddress} does not take
     */
    public function register(string $address, #[SensitiveParameter] string $password, Closure $create): void
    {
        $this->refuseUnlessPlain($address);

        $hashed = $this->hasher->make($password);

        $this->settle($address, static fn (): Authenticatable => $create($hashed));
    }

    /**
     * Register an address whose account is created by code that hashes the password itself, such
     * as Fortify's `CreatesNewUsers`. A taken address then pays one hash of the same password with
     * the same hasher, so both outcomes cost the same. The password is marked as sensitive, as above.
     *
     * @param  Closure(): Authenticatable  $create  creates the account
     *
     * @throws ValidationException at the field `fortify.email` names, for an address {@see PlainAddress} does not take
     */
    public function registerHashingInside(string $address, #[SensitiveParameter] string $password, Closure $create): void
    {
        $this->refuseUnlessPlain($address);

        $this->settle($address, $create, fn (): string => $this->hasher->make($password));
    }

    /**
     * Refuse an address the registration takes from nobody, before anything is hashed or looked up. The default form
     * request holds the same rule, so on Fortify's route its message stands beside those of the other fields.
     *
     * @throws ValidationException
     */
    private function refuseUnlessPlain(string $address): void
    {
        $field = Fortify::email();

        $this->container->make(ValidationFactory::class)->make([$field => $address], [$field => [new PlainAddress]])->validate();
    }

    /**
     * Settle a registration inside the timebox, which neither outcome leaves early.
     *
     * @param  Closure(): Authenticatable  $create
     * @param  (Closure(): string)|null  $equalize  the hash a taken address pays when $create pays its own
     */
    private function settle(string $address, Closure $create, ?Closure $equalize = null): void
    {
        new Timebox()->call(function () use ($address, $create, $equalize): void {
            $this->createOrNotify($address, $create, $equalize);
        }, $this->settings->guardTimeboxMicroseconds());
    }

    /**
     * Create the account of a free address, or tell the holder of a taken one.
     *
     * @param  Closure(): Authenticatable  $create
     * @param  (Closure(): string)|null  $equalize  the hash a taken address pays when $create pays its own
     */
    private function createOrNotify(string $address, Closure $create, ?Closure $equalize): void
    {
        $account = $this->find($address);

        if ($account instanceof Authenticatable) {
            if ($equalize instanceof Closure) {
                $equalize();
            }

            $this->notify($address, $account);

            return;
        }

        try {
            $created = $this->create($create); // savepoint-ok: create() runs the insert in a savepoint where a transaction is open on the accounts' connection
        } catch (UniqueConstraintViolationException|AddressTurnedOutTaken) {
            // The account exists, the winner of the race created it, so its holder is told like any other. Where a
            // transaction is open on the connection accountConnection() gives, create() ran the insert in a savepoint.
            // The failure then took nothing else with it, and every statement that follows still gets an answer, the
            // lookup and those of the mail budget among them.
            $this->notify($address, $this->winner($address));

            return;
        }

        // Over the budget the new account's verification mail stays back, as the notice to a holder does. The
        // event still goes out, because the application's other listeners are owed it, and the mail is stopped
        // on its way.
        if (! $this->budget->spend($this->addressOf($created, $address))) {
            $this->budget->holdVerification($created);
        }

        $this->events->dispatch(new Registered($created));
    }

    /**
     * Run the creator, inside a savepoint wherever a transaction is open on the connection the accounts live on.
     *
     * The creator of a request that loses the race for an address fails at the unique index. PostgreSQL then aborts
     * the transaction around the failed statement, and every later statement in it fails as well: the notice, the mail
     * budget on the database cache store, and whatever the application does after the registration. A savepoint takes
     * the failed insert back alone, as Laravel's own createOrFirst() does. Outside a transaction the insert is a
     * statement of its own, and nothing else is there to lose.
     *
     * @param  Closure(): Authenticatable  $create
     */
    private function create(Closure $create): Authenticatable
    {
        $connection = $this->accountConnection();

        return $connection->transactionLevel() > 0
            ? $connection->transaction(static fn (): Authenticatable => $create())
            : $create();
    }

    /**
     * The connection the accounts live on: the one the model of an Eloquent user provider queries, the one the
     * configuration of a database user provider names, or the default one. A provider of the application's own can
     * read from another connection, and nothing here tells which: one that extends neither of these two, and one that
     * extends the database provider and is given its connection in code.
     */
    private function accountConnection(): ConnectionInterface
    {
        $provider = $this->auth->createUserProvider($this->settings->userProvider());

        if ($provider instanceof EloquentUserProvider) {
            return $provider->createModel()->getConnection();
        }

        return $this->container->make(ConnectionResolverInterface::class)
            ->connection($provider instanceof DatabaseUserProvider ? $this->settings->userProviderConnection() : null);
    }

    /** The account of an address, or the one that holds it with its domain in another script. */
    private function find(string $address): ?Authenticatable
    {
        return $this->lookUp($address) ?? $this->holderInAnotherScript($address);
    }

    /**
     * The account that holds the typed address with its domain in another script, such as `ada@exámple.com` for
     * `ada@xn--exmple-qta.com`. An account can hold such an address from before the registration took ASCII alone.
     *
     * A database can find somebody else by that spelling, on MySQL the account of `ada@example.com`. So an account
     * counts only where the mailer writes the address it holds as the typed one.
     */
    private function holderInAnotherScript(string $address): ?Authenticatable
    {
        if (preg_match('/^(.*@)((?:[^@]*\.)?xn--[^@]*)$/iD', $address, $parts) !== 1) {
            return null;
        }

        $domain = idn_to_utf8($parts[2], IDNA_NONTRANSITIONAL_TO_UNICODE);
        $account = is_string($domain) ? $this->lookUpOutsideAscii($parts[1].$domain) : null;
        $held = PlainAddress::inAscii($this->addressOf($account, ''));

        return $held !== null && strcasecmp($held, $address) === 0 ? $account : null;
    }

    /**
     * The account the user provider finds for an address outside ASCII, or null where the database refuses to look for
     * it: a column in a character set that cannot write the address, such as `ascii` on MySQL, ends the lookup in an
     * error, and no account in it holds the address.
     *
     * Nobody typed this spelling, so the registration goes on with the one they did. Where a transaction is open the
     * lookup runs in a savepoint, for the reason {@see create()} states.
     */
    private function lookUpOutsideAscii(string $address): ?Authenticatable
    {
        $connection = $this->accountConnection();

        try {
            return $connection->transactionLevel() > 0
                ? $connection->transaction(fn (): ?Authenticatable => $this->lookUp($address))
                : $this->lookUp($address);
        } catch (QueryException) {
            return null;
        }
    }

    /**
     * The account the user provider finds for an address, as Fortify's password reset asks for it: under
     * `fortify.email`, which is also the field people sign in with unless they sign in with a username of their own.
     */
    private function lookUp(string $address): ?Authenticatable
    {
        return $this->auth
            ->createUserProvider($this->settings->userProvider())
            ?->retrieveByCredentials([Fortify::email() => $address]);
    }

    /**
     * The account that won the race for an address, looked up once more.
     *
     * Null where the lookup does not see it, and the typed address is told then: a transaction can read from before
     * the race, and a read replica can lag behind. The lookup can also end in a database error. A user provider of
     * the application's own can read from a connection {@see accountConnection()} does not know, the failed insert
     * ran there without a savepoint, and PostgreSQL then answers nothing more in the transaction it aborted.
     */
    private function winner(string $address): ?Authenticatable
    {
        try {
            return $this->find($address);
        } catch (QueryException) {
            return null;
        }
    }

    /** Tell the holder of the account that was found, or the typed address where none was. */
    private function notify(string $typed, ?Authenticatable $account): void
    {
        $address = $this->addressOf($account, $typed);

        $this->budget->send($address, function () use ($address, $account): void {
            $notification = $this->container->make($this->settings->noticeNotification());

            if (! $notification instanceof Notification) {
                return;
            }

            if ($account instanceof Authenticatable && method_exists($account, 'notify')) {
                $account->notify($notification);

                return;
            }

            new AnonymousNotifiable()->route('mail', $address)->notify($notification);
        });
    }

    /**
     * The address the account holds, or the typed one where there is no account or it names no address.
     *
     * The two can differ. MySQL compares an address by its base letters under `utf8mb4_unicode_ci`, so
     * `ada@example.com` finds an account that holds `adá@example.com`, a user provider can find an account by a second
     * address of its own, and a creator can store an address in another spelling than the typed one. Counted under the
     * typed address, every such address would send the same inbox another mail, and a notice sent there could reach
     * somebody else. A model can cast its address to an object, whose text counts.
     */
    private function addressOf(?Authenticatable $account, string $typed): string
    {
        $held = data_get($account, Fortify::email());

        if ($held instanceof Stringable) {
            $held = (string) $held;
        }

        return is_string($held) && $held !== '' ? $held : $typed;
    }
}
