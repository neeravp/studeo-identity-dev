<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Studeo\IdentityDev\Console\SanitizeCommand;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevRemoteUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Support\RealCopy;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config([
        'app.debug' => true,
        'hashing.bcrypt.rounds' => 4,
        'session.driver' => 'database',
        'identity.password.uncompromised' => false,
        'database.connections.remote' => ['driver' => 'pgsql', 'host' => 'db.example.com', 'port' => 5432, 'database' => 'production', 'username' => 'nobody', 'password' => ''],
    ]);
    app()->instance('env', 'local');
    Artisan::registerCommand(app(SanitizeCommand::class));
});

/**
 * @param  array<string, mixed>  $options
 */
function refusalRun(DatabaseTestCase $test, array $options = []): PendingCommand
{
    $command = $test->artisan('identity-dev:sanitize', $options);
    assert($command instanceof PendingCommand);

    return $command;
}

/**
 * A refusal runs without any question, so the whole message is read from the output of the command.
 *
 * @param  array<string, mixed>  $options
 * @return array{int, string}
 */
function refusalOutput(array $options = ['--dry-run' => true]): array
{
    $code = Artisan::call('identity-dev:sanitize', $options);

    return [$code, Artisan::output()];
}

function refusalAnswered(PendingCommand $command, string $typed): PendingCommand
{
    return $command->expectsQuestion('Type the name of the database to go on', $typed);
}

function copyIsUntouched(RealCopy $copy): bool
{
    return Hash::check(RealCopy::OLD_PASSWORD, $copy->owner->refresh()->getAuthPassword())
        && $copy->owner->email === 'real.owner@gmail.com'
        && DB::table('passkeys')->count() === 1
        && DB::table('sessions')->count() === 1;
}

it('refuses in an environment other than local and writes nothing', function (string $environment) {
    $copy = RealCopy::make(DevUser::class);
    app()->instance('env', $environment);

    [$code, $output] = refusalOutput();

    expect($code)->toBe(1)
        ->and($output)->toContain('refuses to run in the "'.$environment.'" environment')->toContain('"local"')
        ->and(copyIsUntouched($copy))->toBeTrue();
})->with(['production', 'staging', 'testing', 'Local', 'local-dev']);

it('refuses when the connection of the user model points at a remote host, and names the host and the fix', function () {
    $copy = RealCopy::make(DevUser::class);
    config(['identity.user_model' => DevRemoteUser::class]);

    [$code, $output] = refusalOutput();

    expect($code)->toBe(1)
        ->and($output)->toContain('"remote"')->toContain('db.example.com')->toContain('127.0.0.1')
        ->and(copyIsUntouched($copy))->toBeTrue();
});

it('refuses when the session table is on a connection with a remote host', function () {
    $copy = RealCopy::make(DevUser::class);
    config(['session.connection' => 'remote']);

    [$code, $output] = refusalOutput();

    expect($code)->toBe(1)
        ->and($output)->toContain('"remote"')->toContain('db.example.com')->toContain('127.0.0.1')
        ->and(copyIsUntouched($copy))->toBeTrue();
});

it('does not look at the session connection when the sessions are not in the database', function () {
    /** @var DatabaseTestCase $this */
    RealCopy::make(DevUser::class);
    config(['session.connection' => 'remote', 'session.driver' => 'file']);

    refusalRun($this, ['--dry-run' => true])->assertExitCode(0);
});

it('refuses when the reset tokens are on a connection with a remote host', function () {
    $copy = RealCopy::make(DevUser::class);
    config(['auth.passwords.users.connection' => 'remote']);

    [$code, $output] = refusalOutput();

    expect($code)->toBe(1)
        ->and($output)->toContain('"remote"')->toContain('db.example.com')->toContain('127.0.0.1')
        ->and(copyIsUntouched($copy))->toBeTrue();
});

it('refuses to run without a terminal, because only a person can type the name of the database', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    refusalRun($this, ['--no-interaction' => true])->expectsOutputToContain('terminal')->assertExitCode(1);

    expect(copyIsUntouched($copy))->toBeTrue();
});

it('refuses and writes nothing when the name typed is not the name of the database', function (string $typed) {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    refusalAnswered(refusalRun($this), $typed)->expectsOutputToContain('Nothing was changed')->assertExitCode(1);

    expect(copyIsUntouched($copy))->toBeTrue();
})->with(['a wrong name' => ['production'], 'the name in capitals' => ['IDENTITY_DEV_TEST'], 'the name with a space' => ['identity_dev_test ']]);

it('asks the question before it writes, and goes on when the name is right', function () {
    /** @var DatabaseTestCase $this */
    $copy = RealCopy::make(DevUser::class);

    refusalAnswered(refusalRun($this), (string) DB::connection()->getDatabaseName())->assertExitCode(0);

    expect($copy->owner->refresh()->email)->toEndWith('@identity-dev.test');
});
