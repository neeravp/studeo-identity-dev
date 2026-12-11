<?php

declare(strict_types=1);

use ArrayObject;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Studeo\Identity\Database\Seeders\IdentityRolesSeeder;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Models\RoleHierarchy;
use Studeo\Identity\Models\UserProfile;
use Studeo\Identity\Support\AbilityRegistry;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Exceptions\RealOwnerExistsException;
use Studeo\IdentityDev\Exceptions\SeederRefusedException;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\SeededUser;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUlidUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUserModel;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUuidUser;
use Studeo\IdentityDev\Tests\Fixtures\Seeders\HostAfterSeedSeeder;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['hashing.bcrypt.rounds' => 4]);
    app(AbilityRegistry::class)->register(['forum.post.edit', 'shop.order.view', 'back_office.report.view']);
});

function activatePreviewSeederConfig(bool $debug = false): void
{
    app()->instance('env', 'preview');
    config([
        'app.debug' => $debug,
        'app.key' => 'base64:'.base64_encode(str_repeat('p', 32)),
        'identity-dev.preview.secret' => str_repeat('s', 40),
        'identity-dev.preview.host' => 'pmctquest.playstudeo.in',
    ]);
}

/**
 * @template TSeeder of IdentityDevSeeder
 *
 * @param  class-string<TSeeder>  $seeder
 * @return TSeeder
 */
function runPreviewSeeder(string $seeder = IdentityDevSeeder::class): IdentityDevSeeder
{
    $instance = app($seeder)->setContainer(app());
    $instance->__invoke();

    return $instance;
}

/**
 * @return class-string<DevUserModel>
 */
function previewKeyedModel(string $model): string
{
    assert(is_a($model, DevUserModel::class, true));

    return $model;
}

/**
 * @param  class-string<DevUserModel>  $model
 */
function previewKeyedUser(string $model, string $localPart): DevUserModel
{
    return (new $model)->newQuery()->where('email', $localPart.'@identity-dev.test')->firstOrFail();
}

function previewKeyHasType(mixed $key, string $type): bool
{
    return match ($type) {
        'int' => is_int($key),
        'uuid' => is_string($key) && Str::isUuid($key),
        'ulid' => is_string($key) && Str::isUlid($key),
        default => false,
    };
}

/**
 * @return ArrayObject<int, string>
 */
function recordSeededPasswords(): ArrayObject
{
    /** @var ArrayObject<int, string> $recorder */
    $recorder = new ArrayObject;

    $bcrypt = Hash::driver('bcrypt');

    Hash::extend('preview-recording', static fn (): Hasher => new class($bcrypt, $recorder) implements Hasher
    {
        /**
         * @param  ArrayObject<int, string>  $recorder
         */
        public function __construct(
            private Hasher $inner,
            private ArrayObject $recorder,
        ) {}

        /**
         * @return array<string, mixed>
         */
        public function info($hashedValue): array
        {
            return $this->inner->info($hashedValue);
        }

        /**
         * @param  array<string, mixed>  $options
         */
        public function make(#[SensitiveParameter] $value, array $options = []): string
        {
            $this->recorder->append((string) $value);

            return $this->inner->make($value, $options);
        }

        /**
         * @param  array<string, mixed>  $options
         */
        public function check(#[SensitiveParameter] $value, $hashedValue, array $options = []): bool
        {
            return $this->inner->check($value, $hashedValue, $options);
        }

        /**
         * @param  array<string, mixed>  $options
         */
        public function needsRehash($hashedValue, array $options = []): bool
        {
            return $this->inner->needsRehash($hashedValue, $options);
        }
    });

    config(['hashing.driver' => 'preview-recording']);
    Hash::forgetDrivers();

    return $recorder;
}

dataset('preview user key types', [
    'integer key' => [DevUser::class, 'int'],
    'UUID key' => [DevUuidUser::class, 'uuid'],
    'ULID key' => [DevUlidUser::class, 'ulid'],
]);

it('seeds every tier in active preview with debug off and assigns unique 40-character throwaway passwords on each key type', function (string $model, string $type) {
    /** @var DatabaseTestCase $this */
    $model = previewKeyedModel($model);
    $this->rebuildTablesFor($model);

    activatePreviewSeederConfig(debug: false);
    config([
        'identity.password.min_length' => 12,
        'identity.password.require_letters' => true,
        'identity.password.require_numbers' => true,
        'identity.password.require_symbols' => true,
    ]);

    $recorder = recordSeededPasswords();
    runPreviewSeeder();

    $plaintexts = $recorder->getArrayCopy();
    $accounts = (new $model)->newQuery()->get();

    expect($accounts)->toHaveCount(8)
        ->and((new $model)->newQuery()->where('email', 'not like', '%@identity-dev.test')->count())->toBe(0);

    foreach ($accounts as $account) {
        $hash = (string) $account->getAttribute('password');
        $matching = array_values(array_filter(
            $plaintexts,
            static fn (string $plain): bool => Hash::check($plain, $hash),
        ));

        expect(previewKeyHasType($account->getKey(), $type))->toBeTrue()
            ->and(Hash::check(SeededUser::PASSWORD, $hash))->toBeFalse()
            ->and($matching)->toHaveCount(1);
    }

    expect($plaintexts)->toHaveCount(8)
        ->and(array_unique($plaintexts))->toHaveCount(8);

    foreach ($plaintexts as $plain) {
        expect(strlen($plain))->toBe(40)
            ->and($plain)->not->toBe(SeededUser::PASSWORD);
    }

    expect(app(RoleHierarchy::class)->rank(previewKeyedUser($model, 'owner')))->toBe(RoleHierarchy::OWNER_RANK)
        ->and(previewKeyedUser($model, 'owner')->email_verified_at)->not->toBeNull()
        ->and(app(RoleHierarchy::class)->rank(previewKeyedUser($model, 'global-admin')))->toBe(Tier::GlobalAdmin->rank())
        ->and(app(RoleHierarchy::class)->rank(previewKeyedUser($model, 'domain-admin-forum')))->toBe(Tier::DomainAdmin->rank())
        ->and(app(RoleHierarchy::class)->rank(previewKeyedUser($model, 'user')))->toBe(0)
        ->and(previewKeyedUser($model, 'user')->email_verified_at)->not->toBeNull()
        ->and(previewKeyedUser($model, 'unverified')->email_verified_at)->toBeNull()
        ->and(UserProfile::query()->forUser(previewKeyedUser($model, 'suspended'))->firstOrFail()->isSuspended())->toBeTrue()
        ->and(UserProfile::query()->forUser(previewKeyedUser($model, 'user'))->firstOrFail()->isSuspended())->toBeFalse();
})->with('preview user key types');

it('keeps preview seeding idempotent and preserves existing password hashes on each key type', function (string $model) {
    /** @var DatabaseTestCase $this */
    $model = previewKeyedModel($model);
    $this->rebuildTablesFor($model);
    activatePreviewSeederConfig(debug: false);

    runPreviewSeeder();

    $users = (new $model)->newQuery()->orderBy('email')->pluck('password', 'email')->all();
    $keys = (new $model)->newQuery()->orderBy('email')->pluck('id', 'email')->all();
    $holders = Role::query()->withCount('users')->orderBy('slug')->pluck('users_count', 'slug')->all();

    runPreviewSeeder();

    expect((new $model)->newQuery()->orderBy('email')->pluck('password', 'email')->all())->toBe($users)
        ->and((new $model)->newQuery()->orderBy('email')->pluck('id', 'email')->all())->toBe($keys)
        ->and(Role::query()->withCount('users')->orderBy('slug')->pluck('users_count', 'slug')->all())->toBe($holders);
})->with('preview user key types');

it('closes password login with the local known password for preview-seeded accounts', function () {
    activatePreviewSeederConfig(debug: false);

    runPreviewSeeder();

    expect(Auth::attempt(['email' => 'owner@identity-dev.test', 'password' => SeededUser::PASSWORD]))->toBeFalse()
        ->and(Auth::attempt(['email' => 'user@identity-dev.test', 'password' => SeededUser::PASSWORD]))->toBeFalse();
});

it('does nothing and skips afterSeed in preview when preview config or app key is missing or invalid', function (array $override) {
    activatePreviewSeederConfig(debug: true);
    config($override);

    $seeder = runPreviewSeeder(HostAfterSeedSeeder::class);

    expect(DevUser::query()->count())->toBe(0)
        ->and(Role::query()->count())->toBe(0)
        ->and($seeder->afterSeedCalls)->toBe(0);
})->with([
    'missing secret' => [['identity-dev.preview.secret' => null]],
    'short secret' => [['identity-dev.preview.secret' => 'too-short']],
    'missing host' => [['identity-dev.preview.host' => null]],
    'wildcard host' => [['identity-dev.preview.host' => '*.playstudeo.in']],
    'multi host' => [['identity-dev.preview.host' => 'a.playstudeo.in,b.playstudeo.in']],
    'blank app key' => [['app.key' => '']],
]);

it('refuses with RealOwnerExistsException in active preview, writes nothing, and skips afterSeed when a real owner exists', function () {
    app(IdentityRolesSeeder::class)->setContainer(app())->__invoke();
    $real = new DevUser(['name' => 'Real Owner', 'email' => 'owner@real-company.example', 'password' => 'x']);
    $real->save();
    Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail()->users()->attach($real->getKey());

    activatePreviewSeederConfig(debug: false);
    $seeder = app(HostAfterSeedSeeder::class)->setContainer(app());

    expect(fn () => $seeder->__invoke())->toThrow(RealOwnerExistsException::class)
        ->and(DevUser::query()->count())->toBe(1)
        ->and(Role::query()->where('slug', 'like', 'identity-dev-%')->count())->toBe(0)
        ->and($seeder->afterSeedCalls)->toBe(0);
});

it('runs afterSeed once after seeding completes in local with debug on and in active preview with debug off', function (string $mode) {
    if ($mode === 'local') {
        app()->instance('env', 'local');
        config(['app.debug' => true]);
    } else {
        activatePreviewSeederConfig(debug: false);
    }

    $seeder = runPreviewSeeder(HostAfterSeedSeeder::class);

    expect($seeder->afterSeedCalls)->toBe(1)
        ->and($seeder->usersCountWhenAfterSeedRan)->toBe(8);
})->with([
    'local with debug on' => ['local'],
    'active preview with debug off' => ['preview'],
]);

it('skips afterSeed in local when debug is off', function () {
    app()->instance('env', 'local');
    config(['app.debug' => false]);

    $seeder = runPreviewSeeder(HostAfterSeedSeeder::class);

    expect(DevUser::query()->count())->toBe(0)
        ->and($seeder->afterSeedCalls)->toBe(0);
});

it('still runs afterSeed on an idempotent rerun when seeding is active', function () {
    activatePreviewSeederConfig(debug: false);

    $seeder = app(HostAfterSeedSeeder::class)->setContainer(app());
    $seeder->__invoke();
    $seeder->__invoke();

    expect($seeder->afterSeedCalls)->toBe(2)
        ->and($seeder->usersCountWhenAfterSeedRan)->toBe(8)
        ->and(DevUser::query()->count())->toBe(8);
});

it('still refuses non-local and non-preview environments and skips afterSeed even when preview config is set', function (string $environment) {
    activatePreviewSeederConfig(debug: true);
    app()->instance('env', $environment);

    $seeder = app(HostAfterSeedSeeder::class)->setContainer(app());

    expect(fn () => $seeder->__invoke())->toThrow(SeederRefusedException::class)
        ->and(DevUser::query()->count())->toBe(0)
        ->and($seeder->afterSeedCalls)->toBe(0);
})->with(['production', 'staging', 'testing', 'Preview', 'preview-1']);

it('seeds in preview after IdentityPreviewServiceProvider boots with package preview config', function () {
    activatePreviewSeederConfig(debug: false);
    app()->register(IdentityPreviewServiceProvider::class);

    runPreviewSeeder();

    $accounts = DevUser::query()->get();

    expect($accounts)->toHaveCount(8);

    foreach ($accounts as $account) {
        expect(Hash::check(SeededUser::PASSWORD, (string) $account->getAttribute('password')))->toBeFalse();
    }
});

it('keeps local seeding using the known password even when preview config is present', function () {
    activatePreviewSeederConfig(debug: true);
    app()->instance('env', 'local');

    runPreviewSeeder();

    $passwords = DevUser::query()->pluck('password')->all();

    expect($passwords)->toHaveCount(8);

    foreach ($passwords as $hash) {
        expect(Hash::check(SeededUser::PASSWORD, (string) $hash))->toBeTrue();
    }
});
