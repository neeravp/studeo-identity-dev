<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Seeders;

use Studeo\Identity\Support\UserKey;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;

/**
 * Host subclass fixture recording `afterSeed()` invocations and database user count when the hook runs.
 */
final class HostAfterSeedSeeder extends IdentityDevSeeder
{
    public int $afterSeedCalls = 0;

    public ?int $usersCountWhenAfterSeedRan = null;

    protected function afterSeed(): void
    {
        $this->afterSeedCalls++;
        $this->usersCountWhenAfterSeedRan = UserKey::model()->newQuery()->count();
    }
}
