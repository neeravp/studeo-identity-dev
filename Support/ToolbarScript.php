<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

use RuntimeException;

/**
 * The source of the toolbar's script, read from its file the first time it is asked for and kept for the rest of the process.
 */
final class ToolbarScript
{
    private ?string $source = null;

    public function __construct(private readonly string $path) {}

    public function source(): string
    {
        return $this->source ??= $this->read();
    }

    private function read(): string
    {
        $source = is_file($this->path) ? file_get_contents($this->path) : false;

        return is_string($source) ? $source : throw new RuntimeException("The script of the toolbar is missing: [{$this->path}] cannot be read. Reinstall the package.");
    }
}
