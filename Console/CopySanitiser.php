<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Console;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Laravel\Passkeys\Passkeys;
use Studeo\Identity\Support\Tables;
use Studeo\Identity\Support\UserKey;
use Studeo\IdentityDev\Support\LocalDatabaseHost;
use Studeo\IdentityDev\Support\ReservedAddress;
use Studeo\IdentityDev\Support\SanitizeReport;
use Studeo\IdentityDev\Support\SeededUser;

/**
 * Makes a restored copy of a real database safe to work with. It writes with the query builder, on the connection of the user model, so that no model
 * event, observer or notification runs; the users and the tables of Identity change in one transaction. The framework's hasher makes one hash of the
 * known password for all users. A dry run reads the same rows and counts the same changes and writes nothing.
 */
final class CopySanitiser
{
    private const string USERS = 'Users';

    private const string ADDRESSES = 'Addresses rewritten';

    private const string TWO_FACTOR = 'Two-factor secrets cleared';

    private const string REMEMBER = 'Remember tokens cleared';

    private const array TWO_FACTOR_COLUMNS = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'];

    private const string ACCESS_TOKENS_TABLE = 'personal_access_tokens';

    private const int CHUNK_SIZE = 500;

    public function __construct(
        private Hasher $hasher,
        private DatabaseManager $database,
    ) {}

    public function userConnection(): Connection
    {
        return $this->connectionNamed(UserKey::model()->getConnectionName());
    }

    public function userCount(): int
    {
        return UserKey::model()->newQueryWithoutScopes()->count();
    }

    /**
     * The hosts that are not this machine, for each connection that the command writes to; a connection on this machine has an empty list.
     *
     * @return array<string, list<string>>
     */
    public function remoteHostsByConnection(): array
    {
        $remote = [];

        foreach ($this->connectionNames() as $name) {
            $remote[$name] = LocalDatabaseHost::remoteHosts($this->connectionNamed($name)->getConfig() ?? []);
        }

        return $remote;
    }

    public function run(bool $dryRun): SanitizeReport
    {
        $model = UserKey::model();
        $connection = $this->userConnection();
        $hash = $dryRun ? '' : $this->hasher->make(SeededUser::PASSWORD);

        $counts = $connection->transaction(fn (): array => [
            ...$this->sanitiseUsers($model, $hash, $dryRun),
            ...$this->emptyIdentityTables($connection, $dryRun),
        ]);
        $sessions = $this->emptySessions($dryRun);
        $resetTokens = $this->emptyResetTokens($dryRun);

        return new SanitizeReport(
            [...$counts, 'Sessions deleted' => $sessions ?? 0, 'Reset tokens deleted' => $resetTokens ?? 0],
            $this->noticesAbout($sessions, $resetTokens),
        );
    }

    /**
     * @return list<string>
     */
    private function connectionNames(): array
    {
        $names = [$this->userConnection()->getName(), $this->database->getDefaultConnection()];

        if ($this->sessionsAreInTheDatabase()) {
            $names[] = $this->nameOrDefault(config('session.connection'));
        }

        if ($this->resetTokenTable() !== null) {
            $names[] = $this->nameOrDefault($this->brokerConfig()['connection'] ?? null);
        }

        return array_values(array_unique(array_map(strval(...), array_filter($names))));
    }

    /**
     * @return array<string, int>
     */
    private function sanitiseUsers(Model $model, string $hash, bool $dryRun): array
    {
        $twoFactor = $this->existingColumns($model, self::TWO_FACTOR_COLUMNS);
        $remember = $this->existingColumns($model, [$this->rememberColumn($model)]);
        $counts = [self::USERS => 0, self::ADDRESSES => 0, self::TWO_FACTOR => 0, self::REMEMBER => 0];

        $model->newQueryWithoutScopes()->chunkById(self::CHUNK_SIZE, function (Collection $users) use ($model, $hash, $dryRun, $twoFactor, $remember, &$counts): void {
            foreach ($users as $user) {
                $counts = $this->sum($counts, $this->sanitiseUser($model, $user, $hash, $dryRun, $twoFactor, $remember));
            }
        });

        return $counts;
    }

    /**
     * @param  list<string>  $twoFactor
     * @param  list<string>  $remember
     * @return array<string, int>
     */
    private function sanitiseUser(Model $model, Model $user, string $hash, bool $dryRun, array $twoFactor, array $remember): array
    {
        $rewrites = ! ReservedAddress::isReserved((string) $user->getAttribute('email'));
        $values = ['password' => $hash, ...array_fill_keys([...$twoFactor, ...$remember], null)];

        if ($rewrites) {
            $values['email'] = ReservedAddress::forKey($user->getKey());
        }

        if (! $dryRun) {
            $model->newQueryWithoutScopes()->whereKey($user->getKey())->toBase()->update($values);
        }

        return [
            self::USERS => 1,
            self::ADDRESSES => $rewrites ? 1 : 0,
            self::TWO_FACTOR => $this->holdsAny($user, $twoFactor) ? 1 : 0,
            self::REMEMBER => $this->holdsAny($user, $remember) ? 1 : 0,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function emptyIdentityTables(Connection $connection, bool $dryRun): array
    {
        return [
            'Password flags cleared' => $this->clearPasswordFlags($connection, $dryRun),
            'Passkeys deleted' => $this->emptyPasskeys($dryRun),
            'Pending email changes deleted' => $this->emptyTable($connection, Tables::name('pending_email_changes'), $dryRun),
            'Access tokens deleted' => $this->emptyTable($connection, self::ACCESS_TOKENS_TABLE, $dryRun),
        ];
    }

    /**
     * The two marks that make Identity restrict a sign-in: a password that must change and one that was never checked. The known password has neither.
     */
    private function clearPasswordFlags(Connection $connection, bool $dryRun): int
    {
        $query = $connection->table(Tables::name('user_profiles'))->where(
            fn ($flagged) => $flagged->whereNotNull('password_unchecked_at')->orWhereNotNull('password_change_required_at')
        );
        $count = $query->count();

        if (! $dryRun) {
            $query->update(['password_unchecked_at' => null, 'password_change_required_at' => null]);
        }

        return $count;
    }

    private function emptyPasskeys(bool $dryRun): int
    {
        $model = Passkeys::passkeyModel();
        $query = (new $model)->newQueryWithoutScopes();
        $count = $query->count();

        if (! $dryRun) {
            $query->delete();
        }

        return $count;
    }

    private function emptyTable(Connection $connection, string $table, bool $dryRun): int
    {
        if (! $connection->getSchemaBuilder()->hasTable($table)) {
            return 0;
        }

        $count = $connection->table($table)->count();

        if (! $dryRun) {
            $connection->table($table)->delete();
        }

        return $count;
    }

    /**
     * @return int|null null when the sessions are not kept in the database
     */
    private function emptySessions(bool $dryRun): ?int
    {
        if (! $this->sessionsAreInTheDatabase()) {
            return null;
        }

        $connection = $this->connectionNamed($this->nameOrDefault(config('session.connection')));

        return $this->emptyTable($connection, (string) config('session.table', 'sessions'), $dryRun);
    }

    /**
     * @return int|null null when the reset tokens are not kept in a table
     */
    private function emptyResetTokens(bool $dryRun): ?int
    {
        $config = $this->brokerConfig();
        $table = $this->resetTokenTable();

        if ($table === null) {
            return ($config['driver'] ?? null) === 'cache' ? null : 0;
        }

        return $this->emptyTable($this->connectionNamed($this->nameOrDefault($config['connection'] ?? null)), $table, $dryRun);
    }

    private function sessionsAreInTheDatabase(): bool
    {
        return config('session.driver') === 'database';
    }

    private function resetTokenTable(): ?string
    {
        $table = $this->brokerConfig()['table'] ?? null;

        return is_string($table) && $table !== '' ? $table : null;
    }

    /**
     * The password broker the way Identity finds it: the one that Fortify names, or the default.
     *
     * @return array<string, mixed>
     */
    private function brokerConfig(): array
    {
        $name = config('fortify.passwords');
        $broker = is_string($name) && $name !== '' ? $name : config('auth.defaults.passwords');
        $config = is_string($broker) ? config('auth.passwords.'.$broker) : null;

        return is_array($config) ? $config : [];
    }

    /**
     * @return list<string>
     */
    private function noticesAbout(?int $sessions, ?int $resetTokens): array
    {
        $notices = [];

        if ($sessions === null) {
            $notices[] = 'Sessions are kept by the "'.(string) config('session.driver').'" driver, not in the database; none were touched.';
        }

        if ($resetTokens === null) {
            $notices[] = 'The reset tokens are kept in the cache, not in the database; none were touched.';
        }

        return $notices;
    }

    /**
     * @param  list<string>  $wanted
     * @return list<string>
     */
    private function existingColumns(Model $model, array $wanted): array
    {
        $present = $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());

        return array_values(array_intersect(array_filter($wanted), $present));
    }

    private function rememberColumn(Model $model): string
    {
        return $model instanceof Authenticatable ? (string) $model->getRememberTokenName() : '';
    }

    /**
     * @param  list<string>  $columns
     */
    private function holdsAny(Model $user, array $columns): bool
    {
        foreach ($columns as $column) {
            if ($user->getRawOriginal($column) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, int>  $more
     * @return array<string, int>
     */
    private function sum(array $counts, array $more): array
    {
        foreach ($more as $label => $count) {
            $counts[$label] = ($counts[$label] ?? 0) + $count;
        }

        return $counts;
    }

    private function nameOrDefault(mixed $name): string
    {
        return is_string($name) && $name !== '' ? $name : $this->database->getDefaultConnection();
    }

    private function connectionNamed(?string $name): Connection
    {
        $connection = $this->database->connection($name);
        assert($connection instanceof Connection);

        return $connection;
    }
}
