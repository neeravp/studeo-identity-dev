<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Seeders;

use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * What a host writes to add its own kind of user: the default users and an editor who holds a role of the host.
 */
final class HostDevSeeder extends IdentityDevSeeder
{
    /**
     * @return list<SeededUser>
     */
    protected function users(): array
    {
        return [...parent::users(), SeededUser::ordinary('editor', 'Dev Editor')->withRoles('editor')];
    }
}
