<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;
use Studeo\IdentityDev\Exceptions\RemoteDatabaseException;
use Studeo\IdentityDev\Exceptions\SanitizeRefusedException;
use Studeo\IdentityDev\Support\SanitizeReport;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * For a database that was restored from production: every user gets an address under the reserved domain and the known password, and the secrets,
 * sessions and tokens of the copy go. It runs only in `local`, only against a database on this machine, and only after the person typed the name of
 * the database. `--dry-run` shows the same counts and writes nothing.
 */
final class SanitizeCommand extends Command
{
    protected $signature = 'identity-dev:sanitize {--dry-run : Show what would change and write nothing}';

    protected $description = 'Make a restored copy of a real database safe: every address, password, secret, session and token of its users';

    public function handle(Application $app, CopySanitiser $sanitiser): int
    {
        try {
            $this->ensureLocalEnvironment($app);
            $this->ensureDatabasesAreLocal($sanitiser);
        } catch (SanitizeRefusedException|RemoteDatabaseException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        return $this->option('dry-run') ? $this->previewChanges($sanitiser) : $this->runAfterConfirmation($sanitiser);
    }

    private function ensureLocalEnvironment(Application $app): void
    {
        $environment = $app->environment();

        if ($environment !== 'local') {
            throw new SanitizeRefusedException(is_string($environment) ? $environment : '', self::class);
        }
    }

    private function ensureDatabasesAreLocal(CopySanitiser $sanitiser): void
    {
        foreach ($sanitiser->remoteHostsByConnection() as $connection => $hosts) {
            if ($hosts !== []) {
                throw new RemoteDatabaseException($connection, $hosts);
            }
        }
    }

    private function previewChanges(CopySanitiser $sanitiser): int
    {
        $this->displayTarget($sanitiser);
        $this->displayReport($sanitiser->run(true), 'Would change');

        return self::SUCCESS;
    }

    private function runAfterConfirmation(CopySanitiser $sanitiser): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('The command needs a terminal: only a person can type the name of the database. Run it in a terminal, or add --dry-run to look without writing.');

            return self::FAILURE;
        }

        $this->displayTarget($sanitiser);

        if (! $this->hasTypedTheDatabaseName($sanitiser)) {
            $this->error('The name does not match the database. Nothing was changed.');

            return self::FAILURE;
        }

        $this->displayReport($sanitiser->run(false), 'Changed');
        $this->line('Every account now has the password '.SeededUser::PASSWORD.' and an address of the form <key>@'.SeededUser::DOMAIN.'.');

        return self::SUCCESS;
    }

    private function hasTypedTheDatabaseName(CopySanitiser $sanitiser): bool
    {
        $typed = $this->ask('Type the name of the database to go on');

        return $typed === $sanitiser->userConnection()->getDatabaseName();
    }

    private function displayTarget(CopySanitiser $sanitiser): void
    {
        $connection = $sanitiser->userConnection();
        $config = $connection->getConfig() ?? [];

        $this->line('Database: '.$connection->getDatabaseName().' ('.(string) $connection->getDriverName().'), host '.$this->hostLabel($config).', port '.$this->portLabel($config));
        $this->line('Users in it: '.$sanitiser->userCount());
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function hostLabel(array $config): string
    {
        $host = $config['host'] ?? $config['unix_socket'] ?? null;

        return match (true) {
            is_array($host) => implode(', ', array_filter($host, is_string(...))),
            is_string($host) && $host !== '' => $host,
            default => 'this machine',
        };
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function portLabel(array $config): string
    {
        $port = $config['port'] ?? null;

        return is_scalar($port) && (string) $port !== '' ? (string) $port : 'none';
    }

    private function displayReport(SanitizeReport $report, string $heading): void
    {
        $this->line($heading.':');

        foreach ($report->counts as $label => $count) {
            $this->line("  {$label}: {$count}");
        }

        foreach ($report->notices as $notice) {
            $this->warn($notice);
        }

        $this->line('Names, usernames and profiles are not changed.');
        $this->line('Other tables of the application that hold credentials or real addresses are not touched: OAuth or Passport tokens, social-login links, API keys, queued and failed jobs, notification and audit tables. Check them before you run a queue worker or send mail.');
    }
}
