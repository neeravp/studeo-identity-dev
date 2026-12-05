<?php

declare(strict_types=1);

use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Exceptions\SeederRefusedException;

/*
 * These tests have no tables: a seeder that writes, or reads the database, before it refuses (or when it must do nothing) fails with a query error, not with the expected result.
 */
function seed(): void
{
    app(IdentityDevSeeder::class)->setContainer(app())->__invoke();
}

it('refuses to seed in an environment other than local', function (string $environment) {
    app()->instance('env', $environment);
    config(['app.debug' => true]);

    expect(fn () => seed())->toThrow(SeederRefusedException::class);
})->with(['production', 'staging', 'testing', 'Local', 'local-dev', '']);

it('refuses in an environment other than local also with debug off', function () {
    app()->instance('env', 'production');
    config(['app.debug' => false]);

    expect(fn () => seed())->toThrow(SeederRefusedException::class);
});

it('names the environment, the one it allows and the fix in the refusal', function () {
    app()->instance('env', 'staging');
    config(['app.debug' => true]);

    $message = null;

    try {
        seed();
    } catch (SeederRefusedException $exception) {
        $message = $exception->getMessage();
    }

    expect($message)->toBeString()
        ->toContain('"staging"')
        ->toContain('"local"')
        ->toContain(IdentityDevSeeder::class)
        ->toContain('development dependency');
});

it('does nothing and does not refuse in local with debug off', function () {
    app()->instance('env', 'local');
    config(['app.debug' => false]);

    seed();

    expect(true)->toBeTrue();
});
