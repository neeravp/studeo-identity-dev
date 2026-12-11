<?php

declare(strict_types=1);

use Illuminate\Console\Application as Artisan;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Studeo\IdentityDev\Tests\BootingHostTestCase;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\TestCase;

uses(TestCase::class)->in('Feature');
uses(DatabaseTestCase::class)->in('Database');
uses(BootingHostTestCase::class)->in('Boot');

// A provider that registers a command or cookie exclusion adds to static state: it must not outlive the test.
afterEach(function (): void {
    Artisan::forgetBootstrappers();
    EncryptCookies::flushState();
});
