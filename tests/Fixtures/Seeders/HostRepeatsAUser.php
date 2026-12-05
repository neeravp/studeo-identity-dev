<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Seeders;

use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * A host that names a user of the default list a second time.
 */
final class HostRepeatsAUser extends IdentityDevSeeder
{
    /**
     * @return list<SeededUser>
     */
    protected function users(): array
    {
        return [...parent::users(), SeededUser::globalAdmin()];
    }
}
