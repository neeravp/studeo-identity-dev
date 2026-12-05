<?php

declare(strict_types=1);

use Studeo\IdentityDev\IdentityDevServiceProvider;

it('is not registered in an application that did not register it by hand', function () {
    expect(app()->getProviders(IdentityDevServiceProvider::class))->toBe([]);
});

it('is registered when the host registers it', function () {
    app()->instance('env', 'local');
    app()->register(IdentityDevServiceProvider::class);

    expect(app()->getProviders(IdentityDevServiceProvider::class))->toHaveCount(1);
});
