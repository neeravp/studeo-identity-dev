<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Database\Seeders;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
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
use Studeo\IdentityDev\Support\SeededRoster;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * One user for each tier, a suspended user and an unverified user, all under the reserved address domain with the known password. The seeder acts as the
 * seeded owner and goes only through the Actions of Identity; it is idempotent. A host extends it and overrides `users()` (and, if it needs to, `domains()`).
 * The owner is not in the list: the seeder always makes it, because the other tiers are given by it.
 */
class IdentityDevSeeder extends Seeder
{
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
        $this->ensureLocalEnvironment();

        if (! $this->app->hasDebugModeEnabled()) {
            return;
        }

        $users = $this->checkedUsers();
        $this->warnWhenNoDomain();
        $this->call(IdentityRolesSeeder::class);
        $owner = $this->actor($this->seedOwner());
        $this->defineMissingTierRoles($owner, $users);

        foreach ($users as $user) {
            $this->seedUser($owner, $user);
        }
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

    private function ensureLocalEnvironment(): void
    {
        $environment = $this->app->environment();

        if ($environment !== 'local') {
            throw new SeederRefusedException(is_string($environment) ? $environment : '', static::class);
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

    private function seedOwner(): Model
    {
        $owner = $this->findSeededOwner();

        if ($owner !== null) {
            return $owner;
        }

        $this->ensureNoOtherOwnerExists();

        return $this->createOwner();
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

    private function createOwner(): Model
    {
        $owner = SeededUser::owner();

        return ($this->createAdmin)(CreateAdminInput::fromValidated([
            'name' => $owner->name,
            'email' => $owner->email(),
            'password' => SeededUser::PASSWORD,
            'password_confirmation' => SeededUser::PASSWORD,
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

    private function seedUser(Authenticatable $owner, SeededUser $user): void
    {
        $account = $this->findAccount($user) ?? $this->registerAccount($user);

        $this->verifyWhenWanted($account, $user);
        $this->giveRoles($owner, $account, $user);
        $this->suspendWhenWanted($owner, $account, $user);
    }

    private function findAccount(SeededUser $user): ?Model
    {
        return $this->userModel()->newQuery()->where('email', $user->email())->first();
    }

    private function registerAccount(SeededUser $user): Model
    {
        return ($this->registerUser)(RegisterUserInput::fromValidated([
            'name' => $user->name,
            'email' => $user->email(),
            'password' => SeededUser::PASSWORD,
            'password_confirmation' => SeededUser::PASSWORD,
        ]));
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
