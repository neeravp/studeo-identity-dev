<?php

declare(strict_types=1);

use Studeo\IdentityDev\IdentityDevServiceProvider;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;

it('is not registered in an application that did not register it by hand', function () {
    expect(app()->getProviders(IdentityDevServiceProvider::class))->toBe([])
        ->and(app()->getProviders(IdentityPreviewServiceProvider::class))->toBe([]);
});

it('is registered when the host registers it', function () {
    app()->instance('env', 'local');
    app()->register(IdentityDevServiceProvider::class);

    expect(app()->getProviders(IdentityDevServiceProvider::class))->toHaveCount(1);
});

it('registers the preview provider only when the host registers it in preview', function () {
    app()->instance('env', 'preview');
    app()->register(IdentityPreviewServiceProvider::class);

    expect(app()->getProviders(IdentityPreviewServiceProvider::class))->toHaveCount(1);
});
