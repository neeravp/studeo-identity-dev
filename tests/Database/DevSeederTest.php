<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Studeo\Identity\Database\Seeders\IdentityRolesSeeder;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Models\RoleHierarchy;
use Studeo\Identity\Models\UserProfile;
use Studeo\Identity\Support\AbilityRegistry;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Exceptions\InvalidSeededUserException;
use Studeo\IdentityDev\Exceptions\OwnerCannotActException;
use Studeo\IdentityDev\Exceptions\RealOwnerExistsException;
use Studeo\IdentityDev\Support\SeededUser;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevBareUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Fixtures\Seeders\HostDevSeeder;
use Studeo\IdentityDev\Tests\Fixtures\Seeders\HostLeavesTheDomain;
use Studeo\IdentityDev\Tests\Fixtures\Seeders\HostRepeatsAUser;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['app.debug' => true, 'hashing.bcrypt.rounds' => 4]);
    app()->instance('env', 'local');
    app(AbilityRegistry::class)->register(['forum.post.edit', 'shop.order.view', 'back_office.report.view']);
});

/**
 * @param  class-string<IdentityDevSeeder>  $seeder
 */
function runSeeder(string $seeder = IdentityDevSeeder::class): void
{
    app($seeder)->setContainer(app())->__invoke();
}

function runRolesSeeder(): void
{
    app(IdentityRolesSeeder::class)->setContainer(app())->__invoke();
}

function seeded(string $localPart): DevUser
{
    return DevUser::query()->where('email', $localPart.'@identity-dev.test')->firstOrFail();
}

function rank(DevUser $user): int
{
    return app(RoleHierarchy::class)->rank($user);
}

it('creates a verified owner who holds the owner role', function () {
    runSeeder();

    $owner = seeded('owner');

    expect(rank($owner))->toBe(RoleHierarchy::OWNER_RANK)
        ->and($owner->email_verified_at)->not->toBeNull();
});

it('creates a verified global admin with a role of tier global admin', function () {
    runSeeder();

    $admin = seeded('global-admin');
    $role = Role::query()->forSlug('identity-dev-global-admin')->firstOrFail();

    expect($role->tier)->toBe(Tier::GlobalAdmin)
        ->and($admin->roles()->whereKey($role->getKey())->exists())->toBeTrue()
        ->and(rank($admin))->toBe(Tier::GlobalAdmin->rank())
        ->and($admin->email_verified_at)->not->toBeNull();
});

it('creates a verified domain admin for each domain of the catalogue, each with a role of its own domain', function () {
    runSeeder();

    $roles = Role::query()->where('tier', Tier::DomainAdmin->value)->orderBy('slug')->get();

    expect($roles->pluck('slug')->all())->toBe([
        'identity-dev-domain-admin-back-office',
        'identity-dev-domain-admin-forum',
        'identity-dev-domain-admin-shop',
    ])->and($roles->pluck('domain')->all())->toBe(['back_office', 'forum', 'shop']);

    $forum = seeded('domain-admin-forum');

    expect(app(RoleHierarchy::class)->domainsOf($forum))->toBe(['forum'])
        ->and(rank($forum))->toBe(Tier::DomainAdmin->rank())
        ->and($forum->email_verified_at)->not->toBeNull()
        ->and(seeded('domain-admin-back-office')->exists)->toBeTrue();
});

it('creates a verified ordinary user who is no administrator', function () {
    runSeeder();

    expect(rank(seeded('user')))->toBe(0)
        ->and(seeded('user')->email_verified_at)->not->toBeNull();
});

it('creates a suspended user', function () {
    runSeeder();

    expect(UserProfile::query()->forUser(seeded('suspended'))->firstOrFail()->isSuspended())->toBeTrue()
        ->and(UserProfile::query()->forUser(seeded('user'))->firstOrFail()->isSuspended())->toBeFalse();
});

it('creates a user whose email address is not verified', function () {
    runSeeder();

    expect(seeded('unverified')->email_verified_at)->toBeNull();
});

it('gives every seeded user the known password', function () {
    runSeeder();

    $passwords = DevUser::query()->pluck('password')->all();

    expect($passwords)->toHaveCount(8);

    foreach ($passwords as $hash) {
        expect(Hash::check(SeededUser::PASSWORD, $hash))->toBeTrue();
    }
});

it('writes no user outside the reserved domain', function () {
    runSeeder();

    expect(DevUser::query()->where('email', 'not like', '%@identity-dev.test')->count())->toBe(0)
        ->and(DevUser::query()->count())->toBe(8);
});

it('changes nothing when it runs a second time', function () {
    runSeeder();
    $users = DevUser::query()->orderBy('email')->pluck('password', 'email')->all();
    $holders = Role::query()->withCount('users')->orderBy('slug')->pluck('users_count', 'slug')->all();

    runSeeder();

    expect(DevUser::query()->orderBy('email')->pluck('password', 'email')->all())->toBe($users)
        ->and(Role::query()->withCount('users')->orderBy('slug')->pluck('users_count', 'slug')->all())->toBe($holders);
});

it('gives back the tier role that a half-finished run did not give', function () {
    runSeeder();
    $admin = seeded('global-admin');
    $admin->roles()->detach();

    runSeeder();

    expect(rank($admin))->toBe(Tier::GlobalAdmin->rank());
});

it('verifies the address of a seeded user whose verification a half-finished run did not make', function () {
    runSeeder();
    $user = seeded('user');
    $user->forceFill(['email_verified_at' => null])->save();

    runSeeder();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

it('leaves the name and the password of an existing seeded user as they are', function () {
    runSeeder();
    $user = seeded('user');
    $user->forceFill(['name' => 'Renamed', 'password' => Hash::make('another-long-password-1')])->save();

    runSeeder();

    expect($user->refresh()->name)->toBe('Renamed')
        ->and(Hash::check('another-long-password-1', (string) $user->getAttribute('password')))->toBeTrue();
});

it('keeps a user suspended that is suspended and does not fail on the second run', function () {
    runSeeder();
    runSeeder();

    expect(UserProfile::query()->forUser(seeded('suspended'))->firstOrFail()->isSuspended())->toBeTrue();
});

it('goes on with the seeded user who holds the owner role after a handover', function () {
    runSeeder();
    $owner = seeded('owner');
    $successor = seeded('global-admin');
    $ownerRole = Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail();
    $ownerRole->users()->sync([$successor->getKey()]);
    $owner->roles()->detach();

    runSeeder();

    expect($ownerRole->users()->count())->toBe(1)
        ->and(rank($successor))->toBe(RoleHierarchy::OWNER_RANK);
});

it('refuses and writes nothing when the owner role is held by a user that is not a seeded user', function () {
    runRolesSeeder();
    $real = new DevUser(['name' => 'Real Owner', 'email' => 'owner@real-company.example', 'password' => 'x']);
    $real->save();
    Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail()->users()->attach($real->getKey());

    expect(fn () => runSeeder())->toThrow(RealOwnerExistsException::class)
        ->and(DevUser::query()->count())->toBe(1)
        ->and(Role::query()->where('slug', 'like', 'identity-dev-%')->count())->toBe(0);
});

it('names the owner role and the fix in the refusal for a real owner', function () {
    runRolesSeeder();
    $real = new DevUser(['name' => 'Real Owner', 'email' => 'owner@real-company.example', 'password' => 'x']);
    $real->save();
    Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail()->users()->attach($real->getKey());

    $message = null;

    try {
        runSeeder();
    } catch (RealOwnerExistsException $exception) {
        $message = $exception->getMessage();
    }

    expect($message)->toBeString()->toContain('"admin"')->toContain('identity-dev.test')->toContain('migrate:fresh');
});

it('leaves a role of the host that has the slug of a tier role as it is', function () {
    runRolesSeeder();
    Role::query()->create(['slug' => 'identity-dev-global-admin', 'name' => 'Mine', 'tier' => Tier::Ordinary->value]);

    runSeeder();

    $role = Role::query()->forSlug('identity-dev-global-admin')->firstOrFail();

    expect($role->name)->toBe('Mine')->and($role->tier)->toBe(Tier::Ordinary);
});

it('adds the users that a host names, under the reserved domain, with the roles of the host', function () {
    runRolesSeeder();
    Role::query()->create(['slug' => 'editor', 'name' => 'Editor', 'tier' => Tier::Ordinary->value]);

    runSeeder(HostDevSeeder::class);

    $editor = seeded('editor');

    expect($editor->roles()->where('slug', 'editor')->exists())->toBeTrue()
        ->and(DevUser::query()->count())->toBe(9);
});

it('refuses an address of a host seeder that leaves the reserved domain', function () {
    expect(fn () => runSeeder(HostLeavesTheDomain::class))->toThrow(InvalidSeededUserException::class)
        ->and(DevUser::query()->count())->toBe(0);
});

it('seeds a user that a host names twice once, and defines the role of the tier once', function () {
    runSeeder(HostRepeatsAUser::class);

    expect(DevUser::query()->count())->toBe(8)
        ->and(Role::query()->forSlug('identity-dev-global-admin')->count())->toBe(1);
});

it('finds the user model through the guard when the host leaves the user model key unset', function () {
    config(['identity.user_model' => null]);

    runRolesSeeder();
    runSeeder();

    expect(seeded('owner'))->toBeInstanceOf(DevUser::class);
});

it('refuses to act as an owner whose user model cannot sign in, and names the fix', function () {
    $actor = new ReflectionMethod(IdentityDevSeeder::class, 'actor');

    expect(fn () => $actor->invoke(app(IdentityDevSeeder::class), new DevBareUser))
        ->toThrow(OwnerCannotActException::class, 'Authenticatable');
});
