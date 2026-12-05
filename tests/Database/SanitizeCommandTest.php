<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Studeo\Identity\Models\Role;
use Studeo\IdentityDev\Console\SanitizeCommand;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Support\ReservedAddress;
use Studeo\IdentityDev\Support\SeededUser;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevBareUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUlidUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUserModel;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUuidUser;
use Studeo\IdentityDev\Tests\Support\RealCopy;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['app.debug' => true, 'hashing.bcrypt.rounds' => 4, 'session.driver' => 'database', 'identity.password.uncompromised' => false]);
    app()->instance('env', 'local');
    Artisan::registerCommand(app(SanitizeCommand::class));
});

dataset('copied user models', [
    'integer key' => [DevUser::class],
    'UUID key' => [DevUuidUser::class],
    'ULID key' => [DevUlidUser::class],
]);

/**
 * @return class-string<DevUserModel>
 */
function copiedModel(string $model): string
{
    assert(is_a($model, DevUserModel::class, true));

    return $model;
}

/**
 * The command, with the database name typed at the question, run to its end.
 *
 * @param  array<string, mixed>  $options
 */
function sanitiseRun(DatabaseTestCase $test, array $options = []): PendingCommand
{
    $command = $test->artisan('identity-dev:sanitize', $options);
    assert($command instanceof PendingCommand);

    return $command->expectsQuestion('Type the name of the database to go on', DB::connection()->getDatabaseName());
}

/**
 * @return list<string>
 */
function copiedEmails(string $model): array
{
    return array_values(DB::table((new (copiedModel($model)))->getTable())->orderBy('email')->pluck('email')->all());
}

it('rewrites the address of every user to the address built from its key, on a user model with each kind of key', function (string $model) {
    /** @var DatabaseTestCase $this */
    $model = copiedModel($model);
    $this->rebuildTablesFor($model);
    $copy = RealCopy::make($model);

    sanitiseRun($this)->assertExitCode(0);

    expect($copy->owner->refresh()->email)->toBe(ReservedAddress::forKey($copy->owner->getKey()))
        ->and($copy->plain->refresh()->email)->toBe(ReservedAddress::forKey($copy->plain->getKey()))
        ->and(copiedEmails($model))->each->toEndWith('@identity-dev.test');
})->with('copied user models');

it('sets the known password on every user, with one hash for all of them', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    sanitiseRun($this)->assertExitCode(0);

    $hashes = DevUser::query()->pluck('password')->unique()->all();

    expect($hashes)->toHaveCount(1);
    expect(Hash::check(SeededUser::PASSWORD, (string) $hashes[0]))->toBeTrue();
    expect(Hash::check(RealCopy::OLD_PASSWORD, (string) $hashes[0]))->toBeFalse();
    expect($copy->owner->refresh()->getAuthPassword())->toBe($hashes[0]);
});

it('clears the second-factor columns and the remember token of every user', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    sanitiseRun($this)->assertExitCode(0);

    $row = DB::table('users')->where('id', $copy->owner->getKey())->first();

    expect($row)->not->toBeNull()
        ->and($row?->two_factor_secret)->toBeNull()
        ->and($row?->two_factor_recovery_codes)->toBeNull()
        ->and($row?->two_factor_confirmed_at)->toBeNull()
        ->and($row?->remember_token)->toBeNull();
});

it('empties the passkeys, the sessions, the reset tokens, the pending email changes and the access tokens', function () {
    /** @var DatabaseTestCase $this */
    RealCopy::make(DevUser::class);

    sanitiseRun($this)->assertExitCode(0);

    foreach (['passkeys', 'sessions', 'password_reset_tokens', 'identity_pending_email_changes', 'personal_access_tokens'] as $table) {
        expect(DB::table($table)->count())->toBe(0, "the table {$table} still holds rows");
    }
});

it('keeps the roles, who holds them, the verification, the suspension, the names and the username reservations', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);
    $ownerRole = Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail();
    $roles = Role::query()->count();

    sanitiseRun($this)->assertExitCode(0);

    expect($ownerRole->users()->pluck('users.id')->all())->toBe([$copy->owner->getKey()])
        ->and(Role::query()->count())->toBe($roles)
        ->and($copy->owner->refresh()->email_verified_at)->not->toBeNull()
        ->and($copy->plain->refresh()->email_verified_at)->toBeNull()
        ->and($copy->owner->name)->toBe('Name of real.owner@gmail.com')
        ->and(DB::table('identity_user_profiles')->where('user_id', $copy->plain->getKey())->value('suspended_at'))->not->toBeNull()
        ->and(DB::table('identity_username_reservations')->count())->toBe(1);
});

it('clears the two password flags of the profiles', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    sanitiseRun($this)->assertExitCode(0);

    $profile = DB::table('identity_user_profiles')->where('user_id', $copy->owner->getKey())->first();

    expect($profile?->password_unchecked_at)->toBeNull()
        ->and($profile?->password_change_required_at)->toBeNull();
});

it('keeps the address of a user that is already under the reserved domain and sets the known password on it', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    sanitiseRun($this)->assertExitCode(0);

    expect($copy->seeded->refresh()->email)->toBe('user@identity-dev.test')
        ->and(Hash::check(SeededUser::PASSWORD, $copy->seeded->getAuthPassword()))->toBeTrue();
});

it('changes nothing but the password hash when it runs a second time', function () {
    /** @var DatabaseTestCase $this */
    RealCopy::make(DevUser::class);
    sanitiseRun($this)->assertExitCode(0);
    $emails = copiedEmails(DevUser::class);

    sanitiseRun($this)->expectsOutputToContain('Addresses rewritten: 0')->assertExitCode(0);

    expect(copiedEmails(DevUser::class))->toBe($emails)
        ->and(DevUser::query()->count())->toBe(3);
});

it('writes nothing in a dry run, asks nothing, and reports what a real run changes', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);
    $emails = copiedEmails(DevUser::class);
    $expected = ['Users: 3', 'Addresses rewritten: 2', 'Two-factor secrets cleared: 1', 'Remember tokens cleared: 1', 'Password flags cleared: 2', 'Passkeys deleted: 1',
        'Pending email changes deleted: 1', 'Access tokens deleted: 1', 'Sessions deleted: 1', 'Reset tokens deleted: 1'];

    $dry = $this->artisan('identity-dev:sanitize', ['--dry-run' => true, '--no-interaction' => true]);
    assert($dry instanceof PendingCommand);
    $dry->expectsOutputToContain('Would change');

    foreach ($expected as $line) {
        $dry->expectsOutputToContain($line);
    }

    $dry->assertExitCode(0);
    unset($dry);

    expect(copiedEmails(DevUser::class))->toBe($emails)
        ->and(Hash::check(RealCopy::OLD_PASSWORD, $copy->owner->refresh()->getAuthPassword()))->toBeTrue()
        ->and(DB::table('passkeys')->count())->toBe(1)
        ->and(DB::table('sessions')->count())->toBe(1)
        ->and(DB::table('password_reset_tokens')->count())->toBe(1)
        ->and(DB::table('personal_access_tokens')->count())->toBe(1)
        ->and(DB::table('identity_pending_email_changes')->count())->toBe(1)
        ->and(DB::table('identity_user_profiles')->whereNotNull('password_change_required_at')->count())->toBe(1)
        ->and(DB::table('identity_user_profiles')->whereNotNull('password_unchecked_at')->count())->toBe(2)
        ->and(DB::table('users')->whereNotNull('two_factor_secret')->count())->toBe(1)
        ->and(DB::table('users')->whereNotNull('remember_token')->count())->toBe(1);

    $real = sanitiseRun($this)->expectsOutputToContain('Changed');

    foreach ($expected as $line) {
        $real->expectsOutputToContain($line);
    }

    $real->assertExitCode(0);
    unset($real);
});

it('shows the database, the host and the number of users before it asks', function () {
    /** @var DatabaseTestCase $this */
    RealCopy::make(DevUser::class);

    sanitiseRun($this)
        ->expectsOutputToContain('Database: '.DB::connection()->getDatabaseName())
        ->expectsOutputToContain('Users in it: 3')
        ->assertExitCode(0);
});

it('tells which things it did not touch', function () {
    /** @var DatabaseTestCase $this */
    RealCopy::make(DevUser::class);
    config(['session.driver' => 'file']);

    sanitiseRun($this)
        ->expectsOutputToContain('Names, usernames and profiles are not changed')
        ->expectsOutputToContain('Sessions are kept by the "file" driver')
        ->assertExitCode(0);
});

it('sends no notification and fires no model event', function () {
    /** @var DatabaseTestCase $this */
    Notification::fake();
    Event::fake();
    RealCopy::make(DevUser::class);
    $seen = [];
    Event::listen('eloquent.*', function (string $event) use (&$seen): void {
        $seen[] = $event;
    });

    sanitiseRun($this)->assertExitCode(0);

    Notification::assertNothingSent();
    expect(array_filter($seen, fn (string $event): bool => preg_match('/eloquent\.(saving|saved|updating|updated|creating|created|deleting|deleted)/', $event) === 1))->toBe([]);
});

it('writes nothing when two users would get the same address', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);
    DB::table('users')->where('id', $copy->seeded->getKey())->update(['email' => $copy->plain->getKey().'@identity-dev.test']);
    $emails = copiedEmails(DevUser::class);

    expect(fn () => sanitiseRun($this)->run())->toThrow(QueryException::class);

    expect(copiedEmails(DevUser::class))->toBe($emails)
        ->and(DB::table('passkeys')->count())->toBe(1)
        ->and(Hash::check(RealCopy::OLD_PASSWORD, $copy->owner->refresh()->getAuthPassword()))->toBeTrue();
});

it('rewrites a user that a global scope of the model hides', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);
    DevUser::addGlobalScope('hides the plain user', fn ($query) => $query->where('email', '!=', 'jane@example.org'));

    try {
        sanitiseRun($this)->assertExitCode(0);
    } finally {
        DevUser::clearBootedModels();
    }

    expect(DB::table('users')->where('id', $copy->plain->getKey())->value('email'))->toBe(ReservedAddress::forKey($copy->plain->getKey()));
});

it('leaves a copy on which the seeder goes on as the real owner, now under the reserved domain', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);
    sanitiseRun($this)->assertExitCode(0);
    $ownerKey = $copy->owner->getKey();

    app(IdentityDevSeeder::class)->setContainer(app())->__invoke();

    $holders = Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail()->users()->pluck('users.id')->all();

    expect($holders)->toBe([$ownerKey])
        ->and(DevUser::query()->where('email', 'global-admin@identity-dev.test')->exists())->toBeTrue()
        ->and(DevUser::query()->where('email', 'suspended@identity-dev.test')->exists())->toBeTrue()
        ->and(DevUser::query()->count())->toBeGreaterThan(3);
});

it('rewrites every user of a copy that is larger than one chunk', function () {
    /** @var DatabaseTestCase $this */
    $hash = 'a-hash-of-an-old-password';

    foreach (range(1, 11) as $batch) {
        DB::table('users')->insert(array_map(
            fn (int $number): array => ['name' => "User {$number}", 'email' => "person{$number}@example.org", 'password' => $hash, 'created_at' => now(), 'updated_at' => now()],
            range(($batch - 1) * 100 + 1, $batch * 100),
        ));
    }

    sanitiseRun($this)->expectsOutputToContain('Addresses rewritten: 1100')->assertExitCode(0);

    expect(DB::table('users')->count())->toBe(1100)
        ->and(DB::table('users')->where('email', 'not like', '%@identity-dev.test')->count())->toBe(0)
        ->and(DB::table('users')->where('password', $hash)->count())->toBe(0);
});

it('sanitises a user table that has no second-factor columns and no remember token', function () {
    /** @var DatabaseTestCase $this */
    config(['identity.user_model' => DevBareUser::class]);
    DB::table('bare_users')->insert([
        ['name' => 'First', 'email' => 'first@example.org', 'password' => 'old', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Second', 'email' => 'second@example.org', 'password' => 'old', 'created_at' => now(), 'updated_at' => now()],
    ]);

    sanitiseRun($this)->assertExitCode(0);

    $first = DevBareUser::query()->orderBy('id')->firstOrFail();

    expect(DevBareUser::query()->orderBy('id')->pluck('email')->all())->toBe([ReservedAddress::forKey($first->getKey()), ReservedAddress::forKey($first->getKey() + 1)])
        ->and(Hash::check(SeededUser::PASSWORD, (string) $first->getAttribute('password')))->toBeTrue();
});
