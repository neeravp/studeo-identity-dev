<?php

declare(strict_types=1);

use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;

it('restricts a user with an unverified email address when the provider is not registered', function () {
    /** @var DatabaseTestCase $this */
    $response = RestrictionProbe::ask($this, RestrictionProbe::unverified());

    expect($response->getStatusCode())->toBe(428)
        ->and($response->json('code'))->toBe('email_verification_required');
});

it('lets the same user through when the provider is registered in local with debug on', function () {
    /** @var DatabaseTestCase $this */
    $user = RestrictionProbe::unverified();
    RestrictionProbe::registerInLocal();

    expect(RestrictionProbe::ask($this, $user)->getStatusCode())->not->toBe(428);
});

it('sets the key to false even when the host sets it to true itself', function () {
    config(['identity.require_verified_email' => true]);

    RestrictionProbe::registerInLocal();

    expect(config('identity.require_verified_email'))->toBeFalse();
});

it('leaves the key with the value of the host in local with debug off', function () {
    config(['identity.require_verified_email' => true]);

    RestrictionProbe::registerInLocal(debug: false);

    expect(config('identity.require_verified_email'))->toBeTrue();
});
