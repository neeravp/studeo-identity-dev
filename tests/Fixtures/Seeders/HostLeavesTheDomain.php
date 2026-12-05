<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Seeders;

use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * A host that tries to name an address outside the reserved domain.
 */
final class HostLeavesTheDomain extends IdentityDevSeeder
{
    /**
     * @return list<SeededUser>
     */
    protected function users(): array
    {
        return [SeededUser::ordinary('someone@example.com', 'Someone')];
    }
}
