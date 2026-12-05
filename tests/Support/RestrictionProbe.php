<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Testing\TestResponse;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\IdentityDevServiceProvider;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users in the state of the seeded ones and a request that Identity's restriction middleware guards, so that the relaxation tests name them in one place.
 */
final class RestrictionProbe
{
    /**
     * A verified global administrator without a second factor: the restriction on the second factor applies to this user when the default stands.
     */
    public static function administrator(): DevUser
    {
        $user = self::user(verified: true);
        self::role()->users()->attach($user->getKey());

        return $user;
    }

    /**
     * An ordinary user whose email address is not verified.
     */
    public static function unverified(): DevUser
    {
        return self::user(verified: false);
    }

    /**
     * A route of Identity that is not on the allow-list of any restriction, asked as the user.
     *
     * @return TestResponse<Response>
     */
    public static function ask(DatabaseTestCase $test, DevUser $user): TestResponse
    {
        return $test->actingAs($user, (string) config('fortify.guard'))->getJson('/api/identity/sessions');
    }

    /**
     * What a host does in `local`: the environment name and debug are set, then the provider is registered by hand.
     */
    public static function registerInLocal(bool $debug = true): void
    {
        app()->instance('env', 'local');
        config(['app.debug' => $debug]);
        app()->register(IdentityDevServiceProvider::class);
    }

    /**
     * What a host with a stateful API does: the API group starts the session. Called before the first request, because a route keeps its stack once it has been asked.
     */
    public static function startApiSession(): void
    {
        app(Kernel::class)->prependMiddlewareToGroup('api', StartSession::class);
    }

    private static function user(bool $verified): DevUser
    {
        $user = new DevUser(['name' => 'Probe', 'email' => fake()->unique()->safeEmail(), 'password' => 'a-long-test-password']);
        $user->email_verified_at = $verified ? now() : null;
        $user->save();

        return $user;
    }

    private static function role(): Role
    {
        return Role::firstOrCreate(['slug' => 'global-admin'], ['name' => 'Global admin', 'tier' => Tier::GlobalAdmin]);
    }
}
