<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Studeo\Identity\Support\AbilityCatalogue;
use Studeo\Identity\Support\Tables;
use Studeo\Identity\Support\UserKey;

/**
 * The users that the toolbar may show and become: the ones under the reserved address domain, and no others. The domain is in every query as a fixed
 * condition; what a visitor types only narrows the list inside it, and the one thing the visitor names to sign in is a local part that this class completes
 * with the domain. Identity's tables are named through `Tables`, and the user model and its key through `UserKey`.
 */
final class ReservedUsers
{
    public const int LIMIT = 20;

    public const int TERM_LENGTH = 64;

    private const string ESCAPE = '!';

    public function __construct(private readonly AbilityCatalogue $catalogue) {}

    /**
     * The users of the roster that exist, in the order of the roster, and then up to a limit of the other users of the domain, by address. A term narrows
     * both by a part of the name, the address or the slug of a role.
     *
     * @return array{seeded: list<ToolbarUser>, found: list<ToolbarUser>}
     */
    public function listing(string $term): array
    {
        $term = $this->cleaned($term);
        $roster = $this->roster();
        $addresses = array_keys($roster);

        $seeded = $this->narrowed($this->reserved()->whereIn('email', $addresses), $term)->get();
        $found = $this->narrowed($this->reserved()->whereNotIn('email', $addresses), $term)->orderBy('email')->limit(self::LIMIT)->get();
        $roles = $this->rolesOf([...$seeded->modelKeys(), ...$found->modelKeys()]);

        return [
            'seeded' => $this->inRosterOrder(array_values($seeded->all()), $roster, $roles),
            'found' => array_map(fn (Model $user): ToolbarUser => $this->line($user, null, $roles), array_values($found->all())),
        ];
    }

    /**
     * The user whose address is the local part under the reserved domain, or null when there is none or the local part is not one that an address can have.
     */
    public function find(string $who): ?Authenticatable
    {
        if (strlen($who) > self::TERM_LENGTH || preg_match(SeededUser::LOCAL_PART_PATTERN, $who) !== 1) {
            return null;
        }

        $user = $this->users()->where('email', $who.'@'.SeededUser::DOMAIN)->first();

        return $user instanceof Authenticatable ? $user : null;
    }

    /**
     * @return array<string, SeededUser> the default users by address
     */
    private function roster(): array
    {
        $roster = [];

        foreach (SeededRoster::withOwner($this->catalogue->domains()) as $user) {
            $roster[$user->email()] = $user;
        }

        return $roster;
    }

    /**
     * @return Builder<Model>
     */
    private function users(): Builder
    {
        return UserKey::model()->newQuery();
    }

    /**
     * @return Builder<Model>
     */
    private function reserved(): Builder
    {
        return $this->users()->whereRaw('lower(email) like ?', ['%@'.SeededUser::DOMAIN]);
    }

    private function cleaned(string $term): string
    {
        return mb_strtolower(mb_substr(trim($term), 0, self::TERM_LENGTH));
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function narrowed(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace([self::ESCAPE, '%', '_'], [self::ESCAPE.self::ESCAPE, self::ESCAPE.'%', self::ESCAPE.'_'], $term).'%';

        return $query->where(fn (Builder $group) => $group
            ->whereRaw("lower(email) like ? escape '".self::ESCAPE."'", [$like])
            ->orWhereRaw("lower(name) like ? escape '".self::ESCAPE."'", [$like])
            ->orWhereExists(fn (QueryBuilder $roles) => $this->holdingRoleLike($roles, $like)));
    }

    private function holdingRoleLike(QueryBuilder $query, string $like): void
    {
        $held = Tables::name('role_user');
        $roles = Tables::name('roles');

        $query->selectRaw('1')->from($held)
            ->join($roles, $roles.'.id', '=', $held.'.role_id')
            ->whereColumn($held.'.user_id', UserKey::model()->getQualifiedKeyName())
            ->whereRaw("lower(slug) like ? escape '".self::ESCAPE."'", [$like]);
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return array<string, list<string>> the slugs of the roles, by key of the user
     */
    private function rolesOf(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $held = Tables::name('role_user');
        $roles = Tables::name('roles');
        $rows = UserKey::model()->getConnection()->table($held)
            ->join($roles, $roles.'.id', '=', $held.'.role_id')
            ->whereIn($held.'.user_id', $keys)
            ->orderBy($roles.'.slug')
            ->get([$held.'.user_id as user', $roles.'.slug as slug']);

        $slugs = [];

        foreach ($rows as $row) {
            $slugs[(string) $row->user][] = (string) $row->slug;
        }

        return $slugs;
    }

    /**
     * @param  list<Model>  $users
     * @param  array<string, SeededUser>  $roster
     * @param  array<string, list<string>>  $roles
     * @return list<ToolbarUser>
     */
    private function inRosterOrder(array $users, array $roster, array $roles): array
    {
        $order = array_flip(array_keys($roster));
        usort($users, fn (Model $a, Model $b): int => $order[$this->address($a)] <=> $order[$this->address($b)]);

        return array_map(fn (Model $user): ToolbarUser => $this->line($user, $roster[$this->address($user)], $roles), $users);
    }

    /**
     * @param  array<string, list<string>>  $roles
     */
    private function line(Model $user, ?SeededUser $seeded, array $roles): ToolbarUser
    {
        $email = $this->address($user);
        $key = $user->getKey();
        $name = $user->getAttribute('name');

        return new ToolbarUser(
            who: (string) strstr($email, '@', true),
            name: is_scalar($name) ? (string) $name : '',
            email: $email,
            label: $seeded?->label() ?? '',
            roles: is_scalar($key) ? ($roles[(string) $key] ?? []) : [],
        );
    }

    private function address(Model $user): string
    {
        $email = $user->getAttribute('email');

        return is_scalar($email) ? strtolower((string) $email) : '';
    }
}
