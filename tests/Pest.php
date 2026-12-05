<?php

declare(strict_types=1);

use Illuminate\Console\Application as Artisan;
use Studeo\IdentityDev\Tests\BootingHostTestCase;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\TestCase;

uses(TestCase::class)->in('Feature');
uses(DatabaseTestCase::class)->in('Database');
uses(BootingHostTestCase::class)->in('Boot');

// A provider that registers a command adds a callback to a static list of the console application: it must not outlive the test.
afterEach(fn () => Artisan::forgetBootstrappers());
