<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use Studeo\Identity\Support\AbilityRegistry;
use Studeo\IdentityDev\Support\ReservedUsers;
use Studeo\IdentityDev\Support\ToolbarUser;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::registerInLocal();
    app(AbilityRegistry::class)->register(['forum.post.edit']);
});

/**
 * @return TestResponse<Response>
 */
function toolbarUsers(DatabaseTestCase $test, string $term = ''): TestResponse
{
    return $test->getJson('/identity-dev/users'.($term === '' ? '' : '?q='.rawurlencode($term)));
}

/**
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function toolbarEmails(TestResponse $response, string $group): array
{
    return array_values(array_map(fn (array $user): string => $user['email'], $response->json($group)));
}

it('answers with the seeded users first and the other users of the domain after them', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::many(['owner', 'user', 'global-admin', 'domain-admin-forum']);
    ToolbarProbe::many(['1001', '1002']);

    $response = toolbarUsers($this)->assertOk();

    expect(toolbarEmails($response, 'seeded'))->toBe(['owner@identity-dev.test', 'global-admin@identity-dev.test', 'domain-admin-forum@identity-dev.test', 'user@identity-dev.test'])
        ->and(toolbarEmails($response, 'found'))->toBe(['1001@identity-dev.test', '1002@identity-dev.test']);
});

it('leaves out a seeded user that the database does not have', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::many(['owner']);

    expect(toolbarEmails(toolbarUsers($this), 'seeded'))->toBe(['owner@identity-dev.test']);
});

it('labels each seeded user with the tier or the state that the roster gives it', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::many(['owner', 'global-admin', 'domain-admin-forum', 'user', 'suspended', 'unverified']);

    $labels = array_column(toolbarUsers($this)->json('seeded'), 'label', 'who');

    expect($labels)->toBe([
        'owner' => 'Owner',
        'global-admin' => 'Global admin',
        'domain-admin-forum' => 'Domain admin (forum)',
        'user' => 'User',
        'suspended' => 'Suspended',
        'unverified' => 'Unverified',
    ]);
});

it('never answers with a user outside the reserved domain, whatever the term', function (string $term) {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('real@example.com', 'Real Person');
    ToolbarProbe::user('real@identity-dev.test.example.org', 'Real Person');
    ToolbarProbe::user('identity-dev.test@example.org', 'Real Person');
    ToolbarProbe::user('jane@notidentity-dev.test', 'Real Person');
    ToolbarProbe::many(['7']);

    $response = toolbarUsers($this, $term)->assertOk();

    expect([...toolbarEmails($response, 'seeded'), ...toolbarEmails($response, 'found')])->each->toEndWith('@identity-dev.test')
        ->and([...toolbarEmails($response, 'seeded'), ...toolbarEmails($response, 'found')])->not->toContain('real@example.com', 'jane@notidentity-dev.test');
})->with(['no term' => [''], 'a name' => ['Real'], 'the real address' => ['real@example.com'], 'the domain of another' => ['example.org'], 'the name of the domain' => ['identity-dev']]);

it('finds users by a part of the name, the address or the slug of a role, in any case', function (string $term, array $expected) {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('1001@identity-dev.test', 'Jane Editor');
    ToolbarProbe::user('1002@identity-dev.test', 'John Smith');
    $third = ToolbarProbe::user('1003@identity-dev.test', 'Someone Else');
    ToolbarProbe::giveRole($third, 'forum-moderator');

    expect(toolbarEmails(toolbarUsers($this, $term), 'found'))->toBe($expected);
})->with([
    'a name' => ['JANE', ['1001@identity-dev.test']],
    'a part of a name' => ['smi', ['1002@identity-dev.test']],
    'a part of an address' => ['1002', ['1002@identity-dev.test']],
    'a slug of a role' => ['moderator', ['1003@identity-dev.test']],
    'a slug in capitals' => ['FORUM-MOD', ['1003@identity-dev.test']],
    'nobody' => ['zzz', []],
    'a term with spaces around it' => ['  jane  ', ['1001@identity-dev.test']],
]);

it('takes a percent sign, an underscore and an exclamation mark of the term literally', function (string $term, array $expected) {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('100%_x@identity-dev.test', 'Percent');
    ToolbarProbe::user('1000ax@identity-dev.test', 'Wildcard');
    ToolbarProbe::user('wow!@identity-dev.test', 'Bang');

    expect(toolbarEmails(toolbarUsers($this, $term), 'found'))->toBe($expected);
})->with([
    'a percent sign' => ['%', ['100%_x@identity-dev.test']],
    'a percent and an underscore' => ['0%_', ['100%_x@identity-dev.test']],
    'an underscore' => ['_', ['100%_x@identity-dev.test']],
    'an exclamation mark' => ['!', ['wow!@identity-dev.test']],
    'a wildcard that would match another address' => ['1000_x', []],
]);

it('treats a term that looks like a piece of SQL as text', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::many(['1']);

    expect(toolbarEmails(toolbarUsers($this, "' OR 1=1 --"), 'found'))->toBe([])
        ->and(toolbarEmails(toolbarUsers($this, "x') OR ('1'='1"), 'found'))->toBe([]);
});

it('answers with at most twenty other users, ordered by address', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::many(array_map(fn (int $n): string => sprintf('u%02d', $n), range(25, 1)));

    $emails = toolbarEmails(toolbarUsers($this), 'found');

    expect($emails)->toHaveCount(20)->and($emails[0])->toBe('u01@identity-dev.test')->and($emails[19])->toBe('u20@identity-dev.test');
});

it('cuts a term at sixty-four characters', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('1@identity-dev.test', str_repeat('a', 64).'b');

    expect(toolbarEmails(toolbarUsers($this, str_repeat('a', 64).'zzzz'), 'found'))->toHaveCount(1);
});

it('gives the roles of each user, the seeded ones too', function () {
    /** @var DatabaseTestCase $this */
    $user = ToolbarProbe::user('user@identity-dev.test');
    $other = ToolbarProbe::user('1@identity-dev.test');
    ToolbarProbe::giveRole($user, 'reviewer');
    ToolbarProbe::giveRole($user, 'editor');
    ToolbarProbe::giveRole($other, 'editor');

    $response = toolbarUsers($this);

    expect($response->json('seeded.0.roles'))->toBe(['editor', 'reviewer'])
        ->and($response->json('found.0.roles'))->toBe(['editor']);
});

it('shows the address of the signed-in user, and nothing for a guest', function () {
    /** @var DatabaseTestCase $this */
    $user = ToolbarProbe::user('owner@identity-dev.test');

    expect(toolbarUsers($this)->json('current'))->toBeNull()
        ->and($this->actingAs($user, (string) config('fortify.guard'))->getJson('/identity-dev/users')->json('current'))->toBe('owner@identity-dev.test');
});

it('is a read that needs no token', function () {
    /** @var DatabaseTestCase $this */
    toolbarUsers($this)->assertOk();

    expect(app('router')->getRoutes()->getByName('identity-dev.users')?->methods())->toBe(['GET', 'HEAD']);
});

it('narrows the seeded users by the term too, not only the others', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::many(['owner', 'user', 'global-admin']);
    ToolbarProbe::many(['1001']);

    $response = toolbarUsers($this, 'glob');

    expect(toolbarEmails($response, 'seeded'))->toBe(['global-admin@identity-dev.test'])
        ->and(toolbarEmails($response, 'found'))->toBe([]);
});

it('finds a seeded user by the slug of a role it holds', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::giveRole(ToolbarProbe::user('user@identity-dev.test'), 'forum-moderator');
    ToolbarProbe::user('owner@identity-dev.test');

    expect(toolbarEmails(toolbarUsers($this, 'moderator'), 'seeded'))->toBe(['user@identity-dev.test']);
});

it('trims and lower-cases a term that reaches it without the framework having trimmed it', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('1001@identity-dev.test', 'Jane Editor');

    $listing = app(ReservedUsers::class)->listing("  JANE \n");

    expect(array_map(fn (ToolbarUser $user): string => $user->email, $listing['found']))->toBe(['1001@identity-dev.test']);
});
