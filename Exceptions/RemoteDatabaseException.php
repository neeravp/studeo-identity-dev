<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class RemoteDatabaseException extends RuntimeException
{
    /**
     * @param  list<string>  $hosts
     */
    public function __construct(string $connection, array $hosts)
    {
        $named = implode(', ', $hosts);

        parent::__construct(
            "The database connection \"{$connection}\" points at \"{$named}\", which is not this machine, and nothing was changed. "
            .'The command rewrites every user and deletes sessions and tokens, so it runs only against a database on this machine '
            .'(localhost, 127.0.0.1 or ::1, a socket or a SQLite file). Restore a copy of the data into a local database and set its host to 127.0.0.1; '
            .'a service name of a container setup does not count, so use the address and the published port.'
        );
    }
}
