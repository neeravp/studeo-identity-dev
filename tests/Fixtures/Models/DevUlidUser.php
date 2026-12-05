<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/**
 * The fixture user model with a ULID key, for the tests that run a step on every kind of key.
 */
final class DevUlidUser extends DevUserModel
{
    use HasUlids;
}
