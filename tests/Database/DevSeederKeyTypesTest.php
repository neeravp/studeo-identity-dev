<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Models\RoleHierarchy;
use Studeo\Identity\Models\UserProfile;
use Studeo\Identity\Support\AbilityRegistry;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUlidUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUserModel;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUuidUser;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['app.debug' => true, 'hashing.bcrypt.rounds' => 4]);
    app()->instance('env', 'local');
    app(AbilityRegistry::class)->register(['forum.post.edit', 'shop.order.view', 'back_office.report.view']);
});

function seedTheKeyedUsers(): void
{
    app(IdentityDevSeeder::class)->setContainer(app())->__invoke();
}

/**
 * @return class-string<DevUserModel>
 */
function keyedModel(string $model): string
{
    assert(is_a($model, DevUserModel::class, true));

    return $model;
}

/**
 * @param  class-string<DevUserModel>  $model
 */
function keyedUser(string $model, string $localPart): DevUserModel
{
    return (new $model)->newQuery()->where('email', $localPart.'@identity-dev.test')->firstOrFail();
}

function keyHasType(mixed $key, string $type): bool
{
    return match ($type) {
        'int' => is_int($key),
        'uuid' => is_string($key) && Str::isUuid($key),
        'ulid' => is_string($key) && Str::isUlid($key),
        default => false,
    };
}

dataset('user key types', [
    'integer key' => [DevUser::class, 'int'],
    'UUID key' => [DevUuidUser::class, 'uuid'],
    'ULID key' => [DevUlidUser::class, 'ulid'],
]);

it('seeds the owner, every tier and the three kinds of ordinary user on a user model with each kind of key', function (string $model, string $type) {
    /** @var DatabaseTestCase $this */
    $model = keyedModel($model);
    $this->rebuildTablesFor($model);

    seedTheKeyedUsers();

    $accounts = (new $model)->newQuery()->get();

    expect($accounts)->toHaveCount(8);

    foreach ($accounts as $account) {
        expect(keyHasType($account->getKey(), $type))->toBeTrue();
    }

    expect(app(RoleHierarchy::class)->rank(keyedUser($model, 'owner')))->toBe(RoleHierarchy::OWNER_RANK)
        ->and(app(RoleHierarchy::class)->rank(keyedUser($model, 'global-admin')))->toBe(Tier::GlobalAdmin->rank())
        ->and(app(RoleHierarchy::class)->rank(keyedUser($model, 'domain-admin-forum')))->toBe(Tier::DomainAdmin->rank())
        ->and(app(RoleHierarchy::class)->rank(keyedUser($model, 'user')))->toBe(0)
        ->and(keyedUser($model, 'user')->email_verified_at)->not->toBeNull()
        ->and(keyedUser($model, 'unverified')->email_verified_at)->toBeNull()
        ->and(UserProfile::query()->forUser(keyedUser($model, 'suspended'))->firstOrFail()->isSuspended())->toBeTrue()
        ->and(UserProfile::query()->forUser(keyedUser($model, 'user'))->firstOrFail()->isSuspended())->toBeFalse();
})->with('user key types');

it('keeps the roles and the profiles of the seeded users on the key of their own type', function (string $model, string $type) {
    /** @var DatabaseTestCase $this */
    $model = keyedModel($model);
    $this->rebuildTablesFor($model);

    seedTheKeyedUsers();

    $keys = (new $model)->newQuery()->pluck('id')->map(fn (mixed $key): string => (string) $key)->sort()->values()->all();
    $holders = DB::table('identity_role_user')->pluck('user_id')->map(fn (mixed $key): string => (string) $key)->unique()->sort()->values()->all();
    $profiles = DB::table('identity_user_profiles')->pluck('user_id')->map(fn (mixed $key): string => (string) $key)->sort()->values()->all();
    $integerTypes = ['int', 'integer', 'int2', 'int4', 'int8', 'smallint', 'bigint'];

    expect($profiles)->toBe($keys)
        ->and($holders)->toHaveCount(5)
        ->and(array_diff($holders, $keys))->toBe([])
        ->and(in_array(Schema::getColumnType('identity_role_user', 'user_id'), $integerTypes, true))->toBe($type === 'int');
})->with('user key types');

it('changes nothing when it runs a second time on a user model with each kind of key', function (string $model) {
    /** @var DatabaseTestCase $this */
    $model = keyedModel($model);
    $this->rebuildTablesFor($model);
    seedTheKeyedUsers();
    $users = (new $model)->newQuery()->orderBy('email')->pluck('password', 'email')->all();
    $keys = (new $model)->newQuery()->orderBy('email')->pluck('id', 'email')->all();
    $holders = Role::query()->withCount('users')->orderBy('slug')->pluck('users_count', 'slug')->all();

    seedTheKeyedUsers();

    expect((new $model)->newQuery()->orderBy('email')->pluck('password', 'email')->all())->toBe($users)
        ->and((new $model)->newQuery()->orderBy('email')->pluck('id', 'email')->all())->toBe($keys)
        ->and(Role::query()->withCount('users')->orderBy('slug')->pluck('users_count', 'slug')->all())->toBe($holders);
})->with('user key types');

it('goes on with the seeded user who holds the owner role after a handover on a user model with each kind of key', function (string $model) {
    /** @var DatabaseTestCase $this */
    $model = keyedModel($model);
    $this->rebuildTablesFor($model);
    seedTheKeyedUsers();
    $owner = keyedUser($model, 'owner');
    $successor = keyedUser($model, 'global-admin');
    $ownerRole = Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail();
    $ownerRole->users()->sync([$successor->getKey()]);
    $owner->roles()->detach();

    seedTheKeyedUsers();

    expect($ownerRole->users()->count())->toBe(1)
        ->and(app(RoleHierarchy::class)->rank($successor))->toBe(RoleHierarchy::OWNER_RANK);
})->with('user key types');
