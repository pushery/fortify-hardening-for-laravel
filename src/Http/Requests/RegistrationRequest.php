<?php

declare(strict_types=1);

namespace Pushery\FortifyHardening\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Fortify;
use Pushery\FortifyHardening\Rules\PlainAddress;

/**
 * The registration rules of Fortify's own stub, without the `unique` rule on the address, and with
 * {@see PlainAddress} on it, which refuses an address a registration takes from nobody.
 *
 * Validation runs before the address is looked up, for a free address and a taken one alike, so a
 * deliberately invalid field cannot tell them apart. A `unique` rule would answer the very question
 * the registration keeps closed. `PlainAddress` is the registrar's own rule: here its message stands
 * beside those of the other fields, and it covers a carriage return and a line feed, which Laravel's
 * `email` rule lets through before 13.10.0 and which would end up in the headers of the mails a
 * registration sends. If your registration takes more fields, extend this class or point
 * `fortify-hardening.registration.request` at your own form request, and keep its rules the ones
 * your `CreatesNewUsers` action checks.
 */
class RegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string|ValidationRule|Password>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            Fortify::email() => ['required', 'string', 'email', new PlainAddress, 'max:255'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ];
    }
}
