<?php

declare(strict_types=1);

use Studeo\Identity\Support\EmailVerificationRequirement;
use Studeo\Identity\Support\SecondFactorRequirement;
use Studeo\Identity\Support\SecondFactorScope;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;

/**
 * The relaxations of this package stand on what Identity does with two configuration keys. These tests fail when Identity changes it, before a
 * developer finds out that a restriction came back or that a key the package sets has no effect.
 */
function unverifiedUser(): DevUser
{
    $user = new DevUser(['name' => 'Probe', 'email' => 'probe@identity-dev.test']);
    $user->email_verified_at = null;

    return $user;
}

it('still defines the second factor key in the configuration of Identity', function () {
    expect(config()->has('identity.require_second_factor'))->toBeTrue();
});

it('still defines the email verification key in the configuration of Identity', function () {
    expect(config()->has('identity.require_verified_email'))->toBeTrue();
});

it('still restricts administrators without a second factor by default', function () {
    expect(app(SecondFactorRequirement::class)->scope())->toBe(SecondFactorScope::Admins);
});

it('still restricts a user with an unverified email address by default', function () {
    expect(app(EmailVerificationRequirement::class)->appliesTo(unverifiedUser()))->toBeTrue();
});

it('still reads false in the second factor key as nobody', function () {
    config(['identity.require_second_factor' => false]);

    expect(app(SecondFactorRequirement::class)->scope())->toBe(SecondFactorScope::Nobody);
});

it('still reads false in the email verification key as no restriction of an unverified user', function () {
    config(['identity.require_verified_email' => false]);

    expect(app(EmailVerificationRequirement::class)->appliesTo(unverifiedUser()))->toBeFalse();
});

it('still reads the second factor key when it is asked and not when the requirement is built', function () {
    $requirement = app(SecondFactorRequirement::class);
    config(['identity.require_second_factor' => false]);

    expect($requirement->scope())->toBe(SecondFactorScope::Nobody);
});

it('still reads the email verification key when it is asked and not when the requirement is built', function () {
    $requirement = app(EmailVerificationRequirement::class);
    config(['identity.require_verified_email' => false]);

    expect($requirement->appliesTo(unverifiedUser()))->toBeFalse();
});
