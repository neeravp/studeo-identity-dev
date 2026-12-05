<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The smallest user model of a host: a plain model with a name, an address and a password, and none of the columns that the traits of Fortify add.
 *
 * @property int $id
 */
final class DevBareUser extends Model
{
    protected $table = 'bare_users';

    protected $guarded = [];
}
