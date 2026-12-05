<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Studeo\Identity\Models\Role;
use Studeo\Identity\Models\UserProfile;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;

/**
 * Users under and outside the reserved domain, with roles and a suspension, for the tests of the toolbar's routes.
 */
final class ToolbarProbe
{
    public static function user(string $email, string $name = 'Someone', bool $verified = true): DevUser
    {
        $user = new DevUser(['name' => $name, 'email' => $email, 'password' => 'a-long-test-password']);
        $user->email_verified_at = $verified ? now() : null;
        $user->save();

        return $user;
    }

    public static function suspended(string $email): DevUser
    {
        $user = self::user($email, 'Suspended');
        UserProfile::query()->create(['user_id' => $user->getKey(), 'username' => 'suspended_'.$user->getKey(), 'suspended_at' => now()]);

        return $user;
    }

    public static function giveRole(DevUser $user, string $slug, string $name = 'A role'): void
    {
        Role::firstOrCreate(['slug' => $slug], ['name' => $name, 'tier' => Tier::Ordinary])->users()->attach($user->getKey());
    }

    /**
     * @param  list<string>  $localParts
     */
    public static function many(array $localParts, string $namePrefix = 'Person'): void
    {
        foreach ($localParts as $part) {
            self::user($part.'@identity-dev.test', $namePrefix.' '.$part);
        }
    }
}
