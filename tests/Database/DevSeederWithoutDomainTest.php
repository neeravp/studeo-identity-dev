<?php

declare(strict_types=1);

use Illuminate\Testing\PendingCommand;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;

it('skips the domain admins and says so when the catalogue has no domain', function () {
    /** @var DatabaseTestCase $this */
    config(['app.debug' => true, 'hashing.bcrypt.rounds' => 4]);
    app()->instance('env', 'local');

    $command = $this->artisan('db:seed', ['--class' => IdentityDevSeeder::class]);
    assert($command instanceof PendingCommand);
    $command->expectsOutputToContain('no domain')->assertSuccessful();
    unset($command);

    expect(Role::query()->where('tier', Tier::DomainAdmin->value)->count())->toBe(0)
        ->and(DevUser::query()->where('email', 'like', 'domain-admin-%')->count())->toBe(0)
        ->and(DevUser::query()->count())->toBe(5);
});
