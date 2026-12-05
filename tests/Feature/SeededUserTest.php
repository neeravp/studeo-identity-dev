<?php

declare(strict_types=1);

use Studeo\IdentityDev\Exceptions\InvalidSeededUserException;
use Studeo\IdentityDev\Support\SeededTier;
use Studeo\IdentityDev\Support\SeededUser;

it('builds every address under the reserved domain', function () {
    expect(SeededUser::ordinary('editor', 'Editor')->email())->toBe('editor@identity-dev.test')
        ->and(SeededUser::owner()->email())->toBe('owner@identity-dev.test')
        ->and(SeededUser::globalAdmin()->email())->toBe('global-admin@identity-dev.test');
});

it('names a domain admin and the role of the domain after the domain, with the underscore made a hyphen', function () {
    $user = SeededUser::domainAdmin('back_office');

    expect($user->tier)->toBe(SeededTier::DomainAdmin)
        ->and($user->domain)->toBe('back_office')
        ->and($user->email())->toBe('domain-admin-back-office@identity-dev.test')
        ->and($user->tierRoleSlug())->toBe('identity-dev-domain-admin-back-office');
});

it('gives the global admin a fixed role slug and the owner and an ordinary user none', function () {
    expect(SeededUser::globalAdmin()->tierRoleSlug())->toBe('identity-dev-global-admin')
        ->and(SeededUser::owner()->tierRoleSlug())->toBeNull()
        ->and(SeededUser::ordinary('editor', 'Editor')->tierRoleSlug())->toBeNull();
});

it('keeps the original when a copy is made with another state', function () {
    $user = SeededUser::ordinary('editor', 'Editor');
    $copy = $user->asUnverified()->asSuspended()->withRoles('editor', 'writer');

    expect($user->verified)->toBeTrue()
        ->and($user->suspended)->toBeFalse()
        ->and($user->roles)->toBe([])
        ->and($copy->verified)->toBeFalse()
        ->and($copy->suspended)->toBeTrue()
        ->and($copy->roles)->toBe(['editor', 'writer']);
});

it('uses one known password that is long enough for the default rules', function () {
    expect(strlen(SeededUser::PASSWORD))->toBeGreaterThanOrEqual(12)
        ->and(SeededUser::PASSWORD)->toMatch('/[A-Za-z]/')->toMatch('/[0-9]/');
});

it('names the local part, the reserved domain and an example in the refusal of a bad address', function () {
    $message = (new InvalidSeededUserException('some@one'))->getMessage();

    expect($message)->toContain('"some@one"')->toContain('identity-dev.test')->toContain('"editor"');
});

it('does not let a local part with a line break after it pass the pattern', function () {
    expect(preg_match(SeededUser::LOCAL_PART_PATTERN, 'owner'))->toBe(1)
        ->and(preg_match(SeededUser::LOCAL_PART_PATTERN, "owner\n"))->toBe(0);
});
