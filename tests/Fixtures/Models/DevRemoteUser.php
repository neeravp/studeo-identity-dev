<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Models;

/**
 * A user model that lives on another connection: the tests that point it at a remote host never open that connection.
 *
 * @property int $id
 */
final class DevRemoteUser extends DevUserModel
{
    protected $connection = 'remote';
}
