<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * The users that the seeder makes by default, as data, so that the seeder and the toolbar name the same people. A host that adds users to its own seeder
 * is not in this list: the toolbar finds those by its search.
 */
final class SeededRoster
{
    /**
     * Every default user besides the owner: a global administrator, a domain administrator for each domain, and an ordinary, a suspended and an unverified user.
     *
     * @param  list<string>  $domains
     * @return list<SeededUser>
     */
    public static function forDomains(array $domains): array
    {
        return [
            SeededUser::globalAdmin(),
            ...array_map(SeededUser::domainAdmin(...), $domains),
            SeededUser::ordinary('user', 'Dev User'),
            SeededUser::ordinary('suspended', 'Dev Suspended')->asSuspended(),
            SeededUser::ordinary('unverified', 'Dev Unverified')->asUnverified(),
        ];
    }

    /**
     * The owner first, then every other default user.
     *
     * @param  list<string>  $domains
     * @return list<SeededUser>
     */
    public static function withOwner(array $domains): array
    {
        return [SeededUser::owner(), ...self::forDomains($domains)];
    }
}
