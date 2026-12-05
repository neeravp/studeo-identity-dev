<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Support\AbilityRegistry;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['app.debug' => true, 'hashing.bcrypt.rounds' => 4]);
    app()->instance('env', 'local');
    app(AbilityRegistry::class)->register(['forum.post.edit']);
});

function lookupRunSeederCountingQueries(): int
{
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    app(IdentityDevSeeder::class)->setContainer(app())->__invoke();

    return $queries;
}

/**
 * Users under the reserved domain, made after the owner; the key of the last one is returned.
 */
function lookupAddUsersUnderTheDomain(int $count): int
{
    $hash = DB::table('users')->value('password');

    for ($number = 1; $number <= $count; $number++) {
        DB::table('users')->insert(['name' => "Copied {$number}", 'email' => "{$number}@identity-dev.test", 'password' => $hash, 'created_at' => now(), 'updated_at' => now()]);
    }

    return (int) DB::table('users')->max('id');
}

it('asks the database the same number of questions for the owner however many users sit under the reserved domain, with the owner the last of them', function () {
    /** @var DatabaseTestCase $this */
    app(IdentityDevSeeder::class)->setContainer(app())->__invoke();
    $withFewUsers = lookupRunSeederCountingQueries();

    $last = lookupAddUsersUnderTheDomain(60);
    Role::query()->forSlug((string) config('identity.owner_role'))->firstOrFail()->users()->sync([$last]);
    $withManyUsers = lookupRunSeederCountingQueries();

    expect(DevUser::query()->count())->toBeGreaterThan(60)
        ->and($withManyUsers)->toBe($withFewUsers);
});
