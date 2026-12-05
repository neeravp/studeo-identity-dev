<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Middleware\RefuseEveryRequest;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    app(Kernel::class)->appendMiddlewareToGroup('web', RefuseEveryRequest::class);
    RestrictionProbe::registerInLocal();
    Route::middleware('web')->get('/t/page', fn () => '<html><body>Page</body></html>');
});

it('puts the toolbar on the answer of a middleware of the group that refuses, as Identity answers a suspended user', function () {
    /** @var DatabaseTestCase $this */
    $response = $this->get('/t/page');

    expect($response->getStatusCode())->toBe(403)->and((string) $response->getContent())->toContain('<identity-dev-toolbar');
});
