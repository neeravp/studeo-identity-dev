<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\ReservedAddress;
use Studeo\IdentityDev\Support\SeededRoster;
use Studeo\IdentityDev\Support\SeededTier;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * @param  list<SeededUser>  $users
 * @return list<string>
 */
function rosterLocalParts(array $users): array
{
    return array_map(fn (SeededUser $user): string => $user->localPart, $users);
}

it('lists a global admin, a domain admin for each domain, and an ordinary, a suspended and an unverified user, without the owner', function () {
    expect(rosterLocalParts(SeededRoster::forDomains(['forum', 'back_office'])))
        ->toBe(['global-admin', 'domain-admin-forum', 'domain-admin-back-office', 'user', 'suspended', 'unverified']);
});

it('lists no domain admin when there is no domain', function () {
    expect(rosterLocalParts(SeededRoster::forDomains([])))->toBe(['global-admin', 'user', 'suspended', 'unverified']);
});

it('puts the owner first when it asks for everybody', function () {
    $users = SeededRoster::withOwner(['forum']);

    expect(rosterLocalParts($users))->toBe(['owner', 'global-admin', 'domain-admin-forum', 'user', 'suspended', 'unverified'])
        ->and($users[0]->tier)->toBe(SeededTier::Owner);
});

it('carries the state of each user, so that the toolbar labels them without asking the database', function () {
    $byPart = array_column(SeededRoster::withOwner([]), null, 'localPart');

    expect($byPart['suspended']->suspended)->toBeTrue()
        ->and($byPart['unverified']->verified)->toBeFalse()
        ->and($byPart['user']->suspended)->toBeFalse()
        ->and($byPart['user']->verified)->toBeTrue();
});

it('gives every user an address under the reserved domain', function () {
    foreach (SeededRoster::withOwner(['forum']) as $user) {
        expect(ReservedAddress::isReserved($user->email()))->toBeTrue()
            ->and(preg_match(SeededUser::LOCAL_PART_PATTERN, $user->localPart))->toBe(1);
    }
});
