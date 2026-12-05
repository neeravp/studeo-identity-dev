<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

/**
 * The layering of charter section 1. A file in a layer may name its own layer, the layers listed for it, and, of Identity, only the layers listed for it.
 * The provider at the root and the files of tests are not layered. A folder that is not a layer is a violation: a new folder is the owner's decision.
 */
final class LayerImports
{
    /**
     * @var array<string, list<string>>
     */
    public const array TABLE = [
        'Support' => ['Support'],
        'Exceptions' => ['Exceptions'],
        'Http' => ['Support', 'Exceptions', 'Http'],
        'Console' => ['Support', 'Exceptions', 'Console'],
        'Database/Seeders' => ['Support', 'Exceptions', 'Database/Seeders'],
        'Testing' => ['Support', 'Exceptions', 'Testing'],
    ];

    /**
     * @var array<string, list<string>>
     */
    public const array IDENTITY_TABLE = [
        'Support' => ['Support'],
        'Exceptions' => [],
        'Http' => [],
        'Console' => ['Support'],
        'Database/Seeders' => ['Actions', 'Data', 'Contracts', 'Database', 'Models', 'Support'],
        'Testing' => [],
    ];

    private const string OWN = 'Studeo\\IdentityDev\\';

    private const string IDENTITY = 'Studeo\\Identity\\';

    /**
     * @param  array<string, string>  $files  path => source
     * @return list<string>
     */
    public static function check(array $files): array
    {
        $violations = [];

        foreach ($files as $path => $content) {
            foreach (self::checkFile($path, $content) as $violation) {
                $violations[] = $violation;
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    public static function checkFile(string $path, string $content): array
    {
        if (! self::isLayered($path)) {
            return [];
        }

        $layer = self::layerForPath($path);

        if ($layer === null) {
            return ['Folder ['.explode('/', self::normalize($path))[0]."] in {$path} is not a layer of the charter"];
        }

        return [
            ...self::groupImports($path, $content),
            ...self::ownImports($path, $layer, $content),
            ...self::identityImports($path, $layer, $content),
        ];
    }

    public static function isLayered(string $path): bool
    {
        $normalized = self::normalize($path);

        return str_contains($normalized, '/') && ! str_starts_with($normalized, 'tests/') && ! str_starts_with($normalized, 'config/');
    }

    public static function layerForPath(string $path): ?string
    {
        return self::layerOf(self::normalize($path));
    }

    /**
     * The layer of a name below one of the two namespaces, as a path like `Database/Seeders/Probe`, or the first segment when it is not a layer.
     */
    public static function layerForName(string $relative): string
    {
        return self::layerOf(str_replace('\\', '/', $relative)) ?? explode('/', str_replace('\\', '/', $relative))[0];
    }

    /**
     * @return list<string>
     */
    public static function detectCycles(): array
    {
        $cycles = [];

        foreach (array_keys(self::TABLE) as $node) {
            self::walk($node, [], $cycles);
        }

        return $cycles;
    }

    private static function layerOf(string $normalized): ?string
    {
        if (str_starts_with($normalized.'/', 'Database/Seeders/')) {
            return 'Database/Seeders';
        }

        $top = explode('/', $normalized)[0];

        return isset(self::TABLE[$top]) ? $top : null;
    }

    private static function normalize(string $path): string
    {
        return ltrim(str_replace('\\', '/', $path), './');
    }

    /**
     * @return list<string>
     */
    private static function groupImports(string $path, string $content): array
    {
        if (preg_match('/^use\s+Studeo\\\\(?:Identity|IdentityDev)\\\\\{/m', $content) === 1) {
            return ["File {$path} imports from a Studeo namespace in a group import, which the layer check cannot read"];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private static function ownImports(string $path, string $layer, string $content): array
    {
        $violations = [];

        foreach (self::namesBelow(self::OWN, $content) as $name) {
            $imported = self::layerForName($name);

            if (! isset(self::TABLE[$imported])) {
                $violations[] = "File {$path} in layer [{$layer}] names [{$name}], which is not a layer";
            } elseif (! in_array($imported, self::TABLE[$layer], true)) {
                $violations[] = "File {$path} in layer [{$layer}] illegally imports [{$imported}]";
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private static function identityImports(string $path, string $layer, string $content): array
    {
        $violations = [];

        foreach (self::namesBelow(self::IDENTITY, $content) as $name) {
            $imported = explode('/', str_replace('\\', '/', $name))[0];

            if (! in_array($imported, self::IDENTITY_TABLE[$layer], true)) {
                $violations[] = "File {$path} in layer [{$layer}] may not name [{$imported}] of Identity";
            }
        }

        return $violations;
    }

    /**
     * Every name below a namespace, wherever it stands in the text: a use line, an inline name, a name in a string.
     *
     * @return list<string>
     */
    private static function namesBelow(string $namespace, string $content): array
    {
        $prefix = str_replace('\\\\', '\\\\{1,2}', preg_quote($namespace, '/'));
        $pattern = '/'.$prefix.'((?:[A-Za-z0-9_]+\\\\{1,2})*[A-Za-z0-9_]+)/';
        preg_match_all($pattern, $content, $matches);

        return array_values(array_unique(array_map(fn (string $name): string => str_replace('\\\\', '\\', $name), $matches[1])));
    }

    /**
     * @param  list<string>  $stack
     * @param  list<string>  $cycles
     */
    private static function walk(string $node, array $stack, array &$cycles): void
    {
        if (in_array($node, $stack, true)) {
            $cycles[] = implode(' -> ', [...$stack, $node]);

            return;
        }

        foreach (self::TABLE[$node] ?? [] as $neighbour) {
            if ($neighbour !== $node) {
                self::walk($neighbour, [...$stack, $node], $cycles);
            }
        }
    }
}
