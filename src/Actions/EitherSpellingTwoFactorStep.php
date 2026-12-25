<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Actions;

use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Override;
use Pushery\FortifyHardening\Support\SignInSpelling;

/**
 * Fortify's two-factor step of the sign-in, which checks the password first where the feature is on, handed the
 * address in the spelling its account holds it in.
 *
 * @internal
 */
final readonly class EitherSpellingTwoFactorStep implements RedirectsIfTwoFactorAuthenticatable
{
    public function __construct(
        private RedirectsIfTwoFactorAuthenticatable $step,
        private SignInSpelling $spelling,
    ) {}

    /**
     * @param  mixed  $request  the request, which Fortify's pipeline hands a step untyped
     * @param  mixed  $next  the rest of the pipeline, which Fortify hands a step untyped
     *
     * @phpstan-param  Request  $request
     * @phpstan-param  callable  $next
     *
     * @return mixed what the rest of the pipeline returns, which Fortify leaves untyped
     */
    #[Override]
    public function handle(mixed $request, mixed $next): mixed
    {
        $response = null;

        // The answer leaves through $response, so the closure declares no type of its own.
        $this->spelling->during($request, function () use ($request, $next, &$response): void {
            $response = $this->step->handle($request, $next);
        });

        return $response;
    }
}
