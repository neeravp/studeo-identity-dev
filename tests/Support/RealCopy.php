<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Illuminate\Support\Facades\DB;
use Studeo\Identity\Database\Seeders\IdentityRolesSeeder;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Support\UserProfileAllocator;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUserModel;

/**
 * A database as a developer restores it from production: real addresses, real credentials, and everything that holds a session or a token. The tests of the
 * sanitising command start from it.
 */
final class RealCopy
{
    public const string OLD_PASSWORD = 'an-old-real-password-1';

    public DevUserModel $owner;

    public DevUserModel $plain;

    public DevUserModel $seeded;

    /**
     * @param  class-string<DevUserModel>  $model
     */
    public static function make(string $model): self
    {
        $copy = new self;
        app(IdentityRolesSeeder::class)->setContainer(app())->__invoke();
        $copy->owner = self::user($model, 'real.owner@gmail.com', verified: true);
        $copy->plain = self::user($model, 'jane@example.org', verified: false);
        $copy->seeded = self::user($model, 'user@identity-dev.test', verified: true);
        $copy->giveTheOwnerRole();
        $copy->fillCredentials();
        $copy->fillProfiles();
        $copy->fillTables($model);

        return $copy;
    }

    /**
     * @param  class-string<DevUserModel>  $model
     */
    private static function user(string $model, string $email, bool $verified): DevUserModel
    {
        $user = $model::query()->create(['name' => 'Name of '.$email, 'email' => $email, 'password' => self::OLD_PASSWORD]);
        $user->forceFill(['email_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    private function giveTheOwnerRole(): void
    {
        Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail()->users()->attach($this->owner->getKey());
    }

    private function fillCredentials(): void
    {
        $this->owner->forceFill([
            'remember_token' => 'remember-me',
            'two_factor_secret' => 'a-secret',
            'two_factor_recovery_codes' => 'some-codes',
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    private function fillProfiles(): void
    {
        foreach ([$this->owner, $this->plain, $this->seeded] as $user) {
            app(UserProfileAllocator::class)->ensureFor($user);
        }

        DB::table('identity_user_profiles')->where('user_id', $this->owner->getKey())->update(['password_unchecked_at' => now(), 'password_change_required_at' => now()]);
        DB::table('identity_user_profiles')->where('user_id', $this->plain->getKey())->update(['suspended_at' => now(), 'password_unchecked_at' => now()]);
    }

    private function fillTables(string $model): void
    {
        $key = $this->owner->getKey();
        $now = now();

        DB::table('passkeys')->insert(['user_id' => $key, 'name' => 'Laptop', 'credential_id' => 'credential-1', 'credential' => '{}', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sessions')->insert(['id' => 'session-1', 'user_id' => (string) $key, 'payload' => 'payload', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => 'real.owner@gmail.com', 'token' => 'a-token-hash', 'created_at' => $now]);
        DB::table('personal_access_tokens')->insert(['tokenable_type' => $model, 'tokenable_id' => (string) $key, 'name' => 'phone', 'token' => 'a-token-hash', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('identity_pending_email_changes')->insert([
            'user_id' => $key, 'new_email' => 'new.real@gmail.com', 'old_email' => 'real.owner@gmail.com',
            'requested_at' => $now, 'confirmed_at' => $now, 'apply_after' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('identity_username_reservations')->insert(['username' => 'old-name', 'reserved_by_user_id' => (string) $key, 'reserved_until' => $now->copy()->addDay(), 'created_at' => $now, 'updated_at' => $now]);
    }
}
