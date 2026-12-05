<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Testing;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Date;

/**
 * For a test that acts as a user who meets none of the restrictions of Identity: one call signs the user in, lifts the second-factor and the email
 * restrictions and marks the password as confirmed, for that test only. The application of a test is made again for the next one, so nothing is restored
 * by hand; a plain `actingAs` in any other test still meets the real restrictions. The provider of this package is not needed and the `testing`
 * environment is not relaxed as a whole.
 */
trait InteractsWithIdentity
{
    /**
     * The confirmation is a session value, so a test that sends its requests without a session (a token client of the API) is still answered with 423,
     * as a real client would be. A test that ends the session (a logout) has to call this again afterwards.
     *
     * @return $this
     */
    public function actingAsIdentity(Authenticatable $user, ?string $guard = null): static
    {
        config([
            'identity.require_second_factor' => false,
            'identity.require_verified_email' => false,
        ]);

        $this->withSession(['auth.password_confirmed_at' => Date::now()->unix()]);

        return $this->actingAs($user, $guard ?? config('fortify.guard'));
    }
}
