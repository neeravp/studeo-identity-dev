<?php

declare(strict_types=1);

namespace Studeo\IdentityDev;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ServiceProvider;
use Studeo\IdentityDev\Console\PreviewLinkCommand;
use Studeo\IdentityDev\Exceptions\NotPreviewEnvironmentException;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;

/**
 * Registers client preview mode strictly in the `preview` environment. Never auto-discovered; fails closed when preview secret, host, or app.key
 * are missing or invalid, and never registers the local database sanitising command.
 */
final class IdentityPreviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->ensurePreviewEnvironment();
        $this->mergePreviewConfig();
    }

    public function boot(): void
    {
        $config = $this->app->make(Repository::class);
        $previewConfig = PreviewConfig::fromArray($config->get('identity-dev.preview'));
        $appKey = $this->resolveAppKey($config);

        if ($this->isInactive($previewConfig, $appKey)) {
            return;
        }

        /** @var PreviewConfig $previewConfig */
        /** @var string $appKey */
        $this->registerActivePreview($previewConfig, $appKey);
    }

    private function ensurePreviewEnvironment(): void
    {
        $environment = $this->app->environment();

        if ($environment !== 'preview') {
            throw new NotPreviewEnvironmentException(is_string($environment) ? $environment : '', self::class);
        }
    }

    private function mergePreviewConfig(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make(Repository::class);
        /** @var array<string, mixed> $defaults */
        $defaults = require __DIR__.'/config/identity-dev.php';
        $existing = $config->get('identity-dev', []);
        $merged = is_array($existing) ? array_replace_recursive($defaults, $existing) : $defaults;

        $config->set('identity-dev', $merged);
    }

    private function resolveAppKey(Repository $config): ?string
    {
        $key = $config->get('app.key');

        return is_string($key) && trim($key) !== '' ? $key : null;
    }

    private function isInactive(?PreviewConfig $previewConfig, ?string $appKey): bool
    {
        return $previewConfig === null || $appKey === null;
    }

    private function registerActivePreview(PreviewConfig $previewConfig, string $appKey): void
    {
        $this->app->instance(PreviewConfig::class, $previewConfig);
        $this->app->instance(PreviewGate::class, new PreviewGate($previewConfig, $appKey));
        $this->commands([PreviewLinkCommand::class]);
    }
}
