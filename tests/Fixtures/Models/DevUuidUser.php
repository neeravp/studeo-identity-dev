<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/**
 * The fixture user model with a UUID key, for the tests that run a step on every kind of key.
 */
final class DevUuidUser extends DevUserModel
{
    use HasUuids;
}
