<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Models;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Studeo\Identity\Models\Concerns\HasProfile;
use Studeo\Identity\Models\Concerns\HasRoles;
use Studeo\Identity\Models\Concerns\ResolvesLoginIdentifier;

/**
 * What every fixture user model has in common, whatever its key: the parts of Identity, the table and the attributes. The key is the model's own.
 *
 * @property int|string $id
 * @property string $name
 * @property string $email
 * @property ?CarbonInterface $email_verified_at
 */
abstract class DevUserModel extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use HasProfile, HasRoles, Notifiable, PasskeyAuthenticatable, ResolvesLoginIdentifier, TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    public function getForeignKey(): string
    {
        return 'user_id';
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
