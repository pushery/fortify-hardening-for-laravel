<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Pushery\FortifyHardening\Support\HeldAddress;
use Pushery\FortifyHardening\Support\MarkdownText;
use Pushery\FortifyHardening\Support\Settings;

/**
 * Tells the holder of an address that somebody tried to register an account with it.
 *
 * The registration form answers the person who submitted it the same way whether the address was
 * free or taken, so this mail is where the real holder learns of the attempt. It points at the
 * sign-in page, and at the password reset where the application has one to offer, and it names the
 * address of an account that does not hold it in ASCII, where a mail can show it as it is. It
 * carries no remote image, font or tracking pixel.
 *
 * It is sent at once, the way Laravel sends the verification mail of a new account. An application
 * that queues that mail queues this one too, with a subclass that implements `ShouldQueue` named in
 * `fortify-hardening.registration.notification`, so both answers keep taking the same time.
 *
 * The same subclass can name the application in the subject and greet the holder, by overriding
 * applicationName() and greeting(), for instance where one installation serves several instances.
 */
class AccountAlreadyExistsNotification extends Notification
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return app(Settings::class)->noticeChannels();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = new MailMessage()
            ->subject($this->line('fortify-hardening::messages.notice.subject', ['app' => $this->applicationName($notifiable)]));

        // Laravel's mail header shows Laravel's logo from laravel.com in place of an application name that reads
        // exactly `Laravel`. Under that name the notice renders through a template of its own whose header keeps the
        // name; every other name keeps Laravel's template, and with it what the application published of it.
        if ($this->showsLaravelsLogo()) {
            $mail->markdown('fortify-hardening::mail.notice');
        }

        $greeting = $this->greeting($notifiable);

        if ($greeting !== null) {
            $mail->greeting($greeting instanceof Htmlable ? $greeting : MarkdownText::text($greeting));
        }

        $next = app(Settings::class)->noticeMentionsPasswordReset() ? 'next' : 'next_without_password';

        $mail->line($this->line('fortify-hardening::messages.notice.attempt'));

        $held = $this->heldAddress($notifiable);

        // The registration asks for the ASCII form of such an address, and neither the sign-in nor the password reset
        // finds the account by that form.
        if ($held !== null && ! Str::isAscii($held) && $this->showsAsHeld($held)) {
            $mail->line(MarkdownText::interpolate($this->line('fortify-hardening::messages.notice.address'), ['address' => $held]));
        }

        return $mail
            ->action($this->line('fortify-hardening::messages.notice.action'), $this->signInUrl())
            ->line($this->line("fortify-hardening::messages.notice.{$next}"))
            // A paragraph of its own: the line above is for the holder who tried, this one for everybody
            // else, and as one paragraph the second case ran on into the first.
            ->line($this->line('fortify-hardening::messages.notice.not_you'));
    }

    /**
     * The name the subject gives the application: `app.name`, unless a subclass names another.
     */
    protected function applicationName(object $notifiable): string
    {
        $name = config('app.name');

        return is_string($name) ? $name : '';
    }

    /**
     * The greeting the mail opens with. Null, the default, leaves Laravel's own.
     *
     * The mail is Markdown, so a string is set as text: a name typed into it as a Markdown link or as a
     * web address stays text. An Htmlable is set as it is, for a greeting the subclass builds as Markdown
     * itself, with what it took from the user escaped, as `Support\MarkdownText` does.
     */
    protected function greeting(object $notifiable): Htmlable|string|null
    {
        return null;
    }

    /** The address the account holds. The notice of an account that cannot be notified itself is sent to it. */
    private function heldAddress(object $notifiable): ?string
    {
        if (! $notifiable instanceof AnonymousNotifiable) {
            return HeldAddress::of($notifiable);
        }

        $address = $notifiable->routeNotificationFor('mail');

        return is_string($address) ? $address : null;
    }

    /**
     * Whether the mail shows an address as the account holds it. Where a mail program could find a web address in it,
     * as in `ada@paral·lel.cat` behind the middle dot, a dot becomes a look-alike, and nobody could sign in with a copy
     * of what the mail shows.
     */
    private function showsAsHeld(string $address): bool
    {
        return html_entity_decode((string) MarkdownText::text($address), ENT_QUOTES | ENT_HTML5, 'UTF-8') === $address;
    }

    /** Whether Laravel's mail header would show its logo for the application's name, as it does for `Laravel`. */
    private function showsLaravelsLogo(): bool
    {
        $name = config('app.name');

        return is_string($name) && trim($name) === 'Laravel';
    }

    private function signInUrl(): string
    {
        $route = app(Settings::class)->signInRoute();

        return Route::has($route) ? URL::route($route) : URL::to('/');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function line(string $key, array $replace = []): string
    {
        $line = trans($key, $replace);

        return is_string($line) ? $line : $key;
    }
}
