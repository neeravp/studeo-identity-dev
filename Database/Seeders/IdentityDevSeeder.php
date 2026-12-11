<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Database\Seeders;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Studeo\Identity\Actions\AdministratorExistsAction;
use Studeo\Identity\Actions\AssignRoleAction;
use Studeo\Identity\Actions\CreateAdminAction;
use Studeo\Identity\Actions\DefineRolesAction;
use Studeo\Identity\Actions\ListRolesAction;
use Studeo\Identity\Actions\RegisterUserAction;
use Studeo\Identity\Actions\ShowUserAction;
use Studeo\Identity\Actions\SuspendUserAction;
use Studeo\Identity\Data\CreateAdminInput;
use Studeo\Identity\Data\RegisterUserInput;
use Studeo\Identity\Data\RoleDefinitionInput;
use Studeo\Identity\Database\Seeders\IdentityRolesSeeder;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Support\AbilityCatalogue;
use Studeo\Identity\Support\UserKey;
use Studeo\IdentityDev\Exceptions\InvalidSeededUserException;
use Studeo\IdentityDev\Exceptions\OwnerCannotActException;
use Studeo\IdentityDev\Exceptions\RealOwnerExistsException;
use Studeo\IdentityDev\Exceptions\SeederRefusedException;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\SeededRoster;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * One user for each tier, a suspended user and an unverified user, all under the reserved address domain. In `local` with debug on, accounts receive the
 * known password; in an active `preview` environment (even with debug off), each new account receives a unique random throwaway password. The seeder acts as
 * the seeded owner and goes only through the Actions of Identity; it is idempotent. A host extends it and overrides `users()`, `domains()`, or `afterSeed()`.
 * The owner is not in the list: the seeder always makes it, because the other tiers are given by it.
 */
class IdentityDevSeeder extends Seeder
{
    private const int PREVIEW_PASSWORD_LENGTH = 40;

    public function __construct(
        private Application $app,
        private AbilityCatalogue $catalogue,
        private AdministratorExistsAction $administratorExists,
        private CreateAdminAction $createAdmin,
        private RegisterUserAction $registerUser,
        private AssignRoleAction $assignRole,
        private SuspendUserAction $suspendUser,
        private ListRolesAction $listRoles,
        private DefineRolesAction $defineRoles,
        private ShowUserAction $showUser,
    ) {}

    public function run(): void
    {
        $environment = $this->resolveAllowedEnvironment();

        if (! $this->shouldSeed($environment)) {
            return;
        }

        $this->seedAccounts($environment === 'preview');
        $this->afterSeed();
    }

    /**
     * The users to seed besides the owner. A host calls `parent::users()` and appends its own.
     *
     * @return list<SeededUser>
     */
    protected function users(): array
    {
        return SeededRoster::forDomains($this->domains());
    }

    /**
     * The domains that get a domain admin: the domains of the abilities that the application registered.
     *
     * @return list<string>
     */
    protected function domains(): array
    {
        return $this->catalogue->domains();
    }

    /**
     * Runs after seeded accounts and roles are ensured, only when seeding actually ran.
     */
    protected function afterSeed(): void {}

    private function resolveAllowedEnvironment(): string
    {
        $environment = $this->app->environment();
        $name = is_string($environment) ? $environment : '';

        if (! in_array($name, ['local', 'preview'], true)) {
            throw new SeederRefusedException($name, static::class);
        }

        return $name;
    }

    private function shouldSeed(string $environment): bool
    {
        return match ($environment) {
            'local' => $this->app->hasDebugModeEnabled(),
            'preview' => $this->isPreviewActive(),
            default => false,
        };
    }

    private function isPreviewActive(): bool
    {
        return PreviewConfig::fromArray(config('identity-dev.preview')) !== null && $this->hasAppKey(config('app.key'));
    }

    private function hasAppKey(mixed $key): bool
    {
        return is_string($key) && trim($key) !== '';
    }

    private function seedAccounts(bool $preview): void
    {
        $users = $this->checkedUsers();
        $this->warnWhenNoDomain();
        $this->call(IdentityRolesSeeder::class);
        $owner = $this->actor($this->seedOwner($preview));
        $this->defineMissingTierRoles($owner, $users);

        foreach ($users as $user) {
            $this->seedUser($owner, $user, $preview);
        }
    }

    /**
     * @return list<SeededUser>
     */
    private function checkedUsers(): array
    {
        $users = $this->users();

        foreach ($users as $user) {
            $this->ensureAddressIsValid($user);
        }

        return $users;
    }

    private function ensureAddressIsValid(SeededUser $user): void
    {
        if (preg_match(SeededUser::LOCAL_PART_PATTERN, $user->localPart) !== 1) {
            throw new InvalidSeededUserException($user->localPart);
        }
    }

    private function warnWhenNoDomain(): void
    {
        if ($this->domains() === []) {
            $this->command?->warn('The ability catalogue has no domain, so no domain admin is seeded. Register abilities such as "forum.post.edit" to get one.');
        }
    }

    /**
     * @return Model&Authenticatable
     */
    private function actor(Model $owner): Model
    {
        if (! $owner instanceof Authenticatable) {
            throw new OwnerCannotActException($owner::class);
        }

        return $owner;
    }

    private function seedOwner(bool $preview): Model
    {
        $owner = $this->findSeededOwner();

        if ($owner !== null) {
            return $owner;
        }

        $this->ensureNoOtherOwnerExists();

        return $this->createOwner($preview);
    }

    /**
     * One query through the owner role: a copy of a real database has all its users under the reserved domain once it is sanitised, so the owner is
     * never found by asking about each of them.
     */
    private function findSeededOwner(): ?Model
    {
        $role = Role::query()->forSlug($this->ownerRoleSlug())->first();

        return $role?->users()->where('email', 'like', '%@'.SeededUser::DOMAIN)->first();
    }

    private function ensureNoOtherOwnerExists(): void
    {
        if (($this->administratorExists)()) {
            throw new RealOwnerExistsException($this->ownerRoleSlug());
        }
    }

    private function createOwner(bool $preview): Model
    {
        $owner = SeededUser::owner();
        $password = $this->passwordForNewUser($preview);

        return ($this->createAdmin)(CreateAdminInput::fromValidated([
            'name' => $owner->name,
            'email' => $owner->email(),
            'password' => $password,
            'password_confirmation' => $password,
        ]));
    }

    /**
     * @param  list<SeededUser>  $users
     */
    private function defineMissingTierRoles(Authenticatable $owner, array $users): void
    {
        $definitions = $this->buildMissingDefinitions($owner, $users);

        if ($definitions !== []) {
            ($this->defineRoles)($definitions);
        }
    }

    /**
     * A role that exists is never defined again: the Action would update it, and the role may be the host's.
     *
     * @param  list<SeededUser>  $users
     * @return list<RoleDefinitionInput>
     */
    private function buildMissingDefinitions(Authenticatable $owner, array $users): array
    {
        $known = array_map(fn ($role): string => $role->slug, ($this->listRoles)($owner));
        $definitions = [];

        foreach ($users as $user) {
            $slug = $user->tierRoleSlug();

            if ($slug !== null && ! in_array($slug, $known, true)) {
                $known[] = $slug;
                $definitions[] = $this->buildDefinition($user, $slug);
            }
        }

        return $definitions;
    }

    private function buildDefinition(SeededUser $user, string $slug): RoleDefinitionInput
    {
        return RoleDefinitionInput::fromValidated([
            'slug' => $slug,
            'name' => 'Identity dev '.str_replace('-', ' ', substr($slug, strlen('identity-dev-'))),
            'tier' => $user->tier->value,
            'domain' => $user->domain,
        ]);
    }

    private function seedUser(Authenticatable $owner, SeededUser $user, bool $preview): void
    {
        $account = $this->findAccount($user) ?? $this->registerAccount($user, $preview);

        $this->verifyWhenWanted($account, $user);
        $this->giveRoles($owner, $account, $user);
        $this->suspendWhenWanted($owner, $account, $user);
    }

    private function findAccount(SeededUser $user): ?Model
    {
        return $this->userModel()->newQuery()->where('email', $user->email())->first();
    }

    private function registerAccount(SeededUser $user, bool $preview): Model
    {
        $password = $this->passwordForNewUser($preview);

        return ($this->registerUser)(RegisterUserInput::fromValidated([
            'name' => $user->name,
            'email' => $user->email(),
            'password' => $password,
            'password_confirmation' => $password,
        ]));
    }

    private function passwordForNewUser(bool $preview): string
    {
        return $preview ? Str::password(self::PREVIEW_PASSWORD_LENGTH) : SeededUser::PASSWORD;
    }

    private function verifyWhenWanted(Model $account, SeededUser $user): void
    {
        if ($user->verified && $account instanceof MustVerifyEmail && ! $account->hasVerifiedEmail()) {
            $account->markEmailAsVerified();
        }
    }

    private function giveRoles(Authenticatable $owner, Model $account, SeededUser $user): void
    {
        $tierRole = $user->tierRoleSlug();

        foreach ($tierRole === null ? $user->roles : [$tierRole, ...$user->roles] as $slug) {
            ($this->assignRole)($owner, $account, $slug);
        }
    }

    private function suspendWhenWanted(Authenticatable $owner, Model $account, SeededUser $user): void
    {
        if ($user->suspended && ! $this->isSuspended($owner, $account)) {
            ($this->suspendUser)($owner, $account);
        }
    }

    private function isSuspended(Authenticatable $owner, Model $account): bool
    {
        return ($this->showUser)($owner, $account)->status === 'suspended';
    }

    private function ownerRoleSlug(): string
    {
        return (string) config('identity.owner_role');
    }

    private function userModel(): Model
    {
        return UserKey::model();
    }
}
