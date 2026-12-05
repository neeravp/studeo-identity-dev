<?php

declare(strict_types=1);

use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;

it('restricts an administrator without a second factor when the provider is not registered', function () {
    /** @var DatabaseTestCase $this */
    $response = RestrictionProbe::ask($this, RestrictionProbe::administrator());

    expect($response->getStatusCode())->toBe(428)
        ->and($response->json('code'))->toBe('two_factor_required');
});

it('lets the same administrator through when the provider is registered in local with debug on', function () {
    /** @var DatabaseTestCase $this */
    $administrator = RestrictionProbe::administrator();
    RestrictionProbe::registerInLocal();

    expect(RestrictionProbe::ask($this, $administrator)->getStatusCode())->not->toBe(428);
});

it('sets the key to false even when the host requires a second factor of everybody', function () {
    config(['identity.require_second_factor' => true]);

    RestrictionProbe::registerInLocal();

    expect(config('identity.require_second_factor'))->toBeFalse();
});

it('leaves the key with the value of the host in local with debug off', function () {
    config(['identity.require_second_factor' => true]);

    RestrictionProbe::registerInLocal(debug: false);

    expect(config('identity.require_second_factor'))->toBeTrue();
});
