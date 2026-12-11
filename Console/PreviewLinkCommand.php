<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Studeo\IdentityDev\Exceptions\PreviewLinkRefusedException;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;

/**
 * Mints a signed, host-bound, time-bounded preview unlock URL for the configured preview host. Runs strictly in the `preview` environment.
 */
final class PreviewLinkCommand extends Command
{
    protected $signature = 'identity-dev:preview-link {--expires=1d : Lifetime of the preview link (1d, 2d, or 3d)}';

    protected $description = 'Mint a signed, host-bound preview unlock link for the configured preview host';

    public function handle(Application $app, Repository $config): int
    {
        try {
            $gate = $this->resolvePreviewGate($app, $config);
            $days = $this->resolveExpiryDays();
        } catch (PreviewLinkRefusedException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->displayMintedLink($gate, $days, $this->resolveScheme($config));

        return self::SUCCESS;
    }

    private function resolvePreviewGate(Application $app, Repository $config): PreviewGate
    {
        $this->ensurePreviewEnvironment($app);

        $previewConfig = PreviewConfig::fromArray($config->get('identity-dev.preview'));
        $appKey = $this->resolveAppKey($config);

        if ($this->isMissingConfiguration($previewConfig, $appKey)) {
            throw PreviewLinkRefusedException::forInactiveConfiguration(self::class);
        }

        /** @var PreviewConfig $previewConfig */
        /** @var string $appKey */
        return new PreviewGate($previewConfig, $appKey);
    }

    private function ensurePreviewEnvironment(Application $app): void
    {
        $environment = $app->environment();

        if ($environment !== 'preview') {
            throw PreviewLinkRefusedException::forEnvironment(is_string($environment) ? $environment : '', self::class);
        }
    }

    private function resolveAppKey(Repository $config): ?string
    {
        $key = $config->get('app.key');

        return is_string($key) && trim($key) !== '' ? $key : null;
    }

    private function isMissingConfiguration(?PreviewConfig $previewConfig, ?string $appKey): bool
    {
        return $previewConfig === null || $appKey === null;
    }

    private function resolveExpiryDays(): int
    {
        $option = $this->option('expires');
        $raw = is_string($option) ? $option : '';
        $days = PreviewConfig::parseExpiryDays($raw);

        if ($days === null) {
            throw PreviewLinkRefusedException::forInvalidExpiry($raw);
        }

        return $days;
    }

    private function resolveScheme(Repository $config): string
    {
        $url = $config->get('app.url');

        return $this->isPlainHttpUrl($url) ? 'http' : 'https';
    }

    private function isPlainHttpUrl(mixed $url): bool
    {
        return is_string($url) && str_starts_with(strtolower(trim($url)), 'http://');
    }

    private function displayMintedLink(PreviewGate $gate, int $days, string $scheme): void
    {
        $now = Date::now()->unix();
        $url = $gate->mintLinkUrl($days, $scheme, $now);
        $expiresAt = Date::createFromTimestampUTC($now + ($days * 86400))->toIso8601String();

        $this->line($url);
        $this->line('Expires: '.$expiresAt);
    }
}
