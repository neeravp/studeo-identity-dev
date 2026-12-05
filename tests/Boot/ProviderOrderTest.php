<?php

declare(strict_types=1);

it('sets the second factor key to false although the host provider booted after it and set the key to true', function () {
    expect(config('identity.require_second_factor'))->toBeFalse();
});

it('sets the email verification key to false although the host provider booted after it and set the key to true', function () {
    expect(config('identity.require_verified_email'))->toBeFalse();
});
