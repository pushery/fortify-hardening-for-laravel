<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Support;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Override;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

/**
 * Fortify's two-factor provider, with the mark of a used code kept per account and set once.
 *
 * Before 1.45.0, Fortify marks a used code under the code alone, in the default cache store. A second account that
 * enters the same six digits within the window finds that mark and has its valid code refused, which happens by chance
 * among many accounts. From 1.45.0 on, Fortify marks the last step each account used, still in the default store, and
 * reads a store it cannot reach as one without a mark. Either way it reads the mark before it sets it, so two requests
 * with the same code at the same moment are both taken, and a store that evicts can drop the mark while the code is
 * still good, so the code is taken a second time.
 *
 * This provider marks a used code under a hash of the account's secret and the code, keyed with the application key, in
 * the store `two_factor_codes.store` names. It sets the mark only where none stands, so of two requests with the same
 * code only one is taken, and keeps it for as long as the code is good. The codes, the window and the check are
 * Fortify's: the same engine with the same window.
 *
 * The service provider binds it in place of Fortify's while booting, unless `two_factor_codes.enabled` is off, so a
 * provider of the application's own stays in place with the switch off.
 */
final readonly class SecretKeyedTwoFactorProvider implements TwoFactorAuthenticationProvider
{
    public function __construct(
        private Google2FA $engine,
        private CacheFactory $caches,
        private Settings $settings,
    ) {}

    #[Override]
    public function generateSecretKey(int $secretLength = 16): string
    {
        return $this->engine->generateSecretKey($secretLength);
    }

    /**
     * @param  mixed  $companyName  the application's name, untyped in Fortify's contract
     * @param  mixed  $companyEmail  the account's address or username, untyped in Fortify's contract
     * @param  mixed  $secret  the account's decrypted secret, untyped in Fortify's contract
     */
    #[Override]
    public function qrCodeUrl(mixed $companyName, mixed $companyEmail, #[SensitiveParameter] mixed $secret): string
    {
        return $this->engine->getQRCodeUrl($this->text($companyName), $this->text($companyEmail), $this->text($secret));
    }

    /**
     * Whether the code is valid for the secret now and was not taken for it before.
     *
     * The engine is asked for a code newer than step 0, which every code is, so it answers with the step of the code
     * rather than with true. The mark names the secret and the code, so whether it stands is the whole answer: the
     * store adds it only where none stands, and of two requests with the same code the second finds it. It stays as
     * long as the code is good, the code's own step and the steps of the window on either side of it.
     *
     * @param  mixed  $secret  the account's decrypted secret, untyped in Fortify's contract
     * @param  mixed  $code  the code the person entered, untyped in Fortify's contract
     */
    #[Override]
    public function verify(#[SensitiveParameter] mixed $secret, #[SensitiveParameter] mixed $code): bool
    {
        if (! is_string($secret) || ! is_string($code)) {
            return false;
        }

        $window = $this->settings->twoFactorWindow();

        if ($window !== null) {
            $this->engine->setWindow($window);
        }

        $step = $this->engine->verifyKeyNewer($secret, $code, 0);

        if (! is_int($step)) {
            return false;
        }

        $key = 'fortify-hardening:two-factor-code:'.hash_hmac('sha256', $secret.'|'.$code, $this->settings->secret());
        $seconds = (2 * $this->engine->getWindow() + 1) * $this->engine->getKeyRegeneration();

        return $this->caches->store($this->settings->twoFactorCodeStore())->add($key, $step, $seconds);
    }

    /**
     * A value Fortify hands over as text, as text.
     *
     * @param  mixed  $value  a name, an address or a secret, untyped in Fortify's contract
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
