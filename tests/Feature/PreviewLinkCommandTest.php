<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\PendingCommand;
use Studeo\IdentityDev\Console\PreviewLinkCommand;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Tests\TestCase;

function registerPreviewForLinkCommand(string $appUrl = 'https://pmctquest.playstudeo.in'): PreviewGate
{
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.url' => $appUrl,
        'app.key' => 'base64:preview-command-key',
        'identity-dev.preview.secret' => str_repeat('k', 40),
        'identity-dev.preview.host' => 'pmctquest.playstudeo.in',
    ]);

    app()->register(IdentityPreviewServiceProvider::class);

    return app(PreviewGate::class);
}

it('mints a valid signed preview url with default one-day expiry and prints its utc expiration', function () {
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = registerPreviewForLinkCommand();
        $exitCode = Artisan::call('identity-dev:preview-link');
        $output = Artisan::output();
    } finally {
        Date::setTestNow();
    }

    preg_match('/#grant=([0-9]+\.[0-9a-f]{64})/', $output, $match);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('https://pmctquest.playstudeo.in/identity-dev/unlock#grant=')
        ->and($output)->toContain('Expires: '.Date::createFromTimestampUTC($now + 86400)->toIso8601String())
        ->and($match[1] ?? null)->not->toBeNull()
        ->and($gate->verifyLinkGrant((string) ($match[1] ?? ''), $now))->toBe($now + 86400);
});

it('mints a signed preview url for two or three days and respects http app url scheme', function (string $expires, int $days) {
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = registerPreviewForLinkCommand('http://pmctquest.playstudeo.in');
        $exitCode = Artisan::call('identity-dev:preview-link', ['--expires' => $expires]);
        $output = Artisan::output();
    } finally {
        Date::setTestNow();
    }

    preg_match('/#grant=([0-9]+\.[0-9a-f]{64})/', $output, $match);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('http://pmctquest.playstudeo.in/identity-dev/unlock#grant=')
        ->and($gate->verifyLinkGrant((string) ($match[1] ?? ''), $now))->toBe($now + ($days * 86400));
})->with([
    'two days' => ['2d', 2],
    'three days' => ['3d', 3],
]);

it('refuses invalid expiry options on the preview link command', function (string $expires) {
    /** @var TestCase $this */
    registerPreviewForLinkCommand();

    $command = $this->artisan('identity-dev:preview-link', ['--expires' => $expires]);
    assert($command instanceof PendingCommand);

    $command->expectsOutputToContain('Preview links accept only 1d, 2d, or 3d')
        ->assertExitCode(1);
})->with(['0d', '4d', '24h', 'bogus']);

it('refuses to mint a preview link outside the preview environment', function (string $environment) {
    /** @var TestCase $this */
    app()->instance('env', $environment);
    config([
        'app.key' => 'base64:preview-command-key',
        'identity-dev.preview.secret' => str_repeat('k', 40),
        'identity-dev.preview.host' => 'pmctquest.playstudeo.in',
    ]);

    Artisan::registerCommand(app(PreviewLinkCommand::class));

    $command = $this->artisan('identity-dev:preview-link');
    assert($command instanceof PendingCommand);

    $command->expectsOutputToContain('refuses to run in the "'.$environment.'" environment')
        ->assertExitCode(1);
})->with(['local', 'production', 'testing']);

it('refuses to mint a preview link when preview configuration is inactive', function () {
    /** @var TestCase $this */
    app()->instance('env', 'preview');
    config([
        'app.key' => 'base64:preview-command-key',
        'identity-dev.preview.secret' => 'too-short',
        'identity-dev.preview.host' => 'pmctquest.playstudeo.in',
    ]);

    Artisan::registerCommand(app(PreviewLinkCommand::class));

    $command = $this->artisan('identity-dev:preview-link');
    assert($command instanceof PendingCommand);

    $command->expectsOutputToContain('preview mode is inactive')
        ->assertExitCode(1);
});
