<?php

declare(strict_types=1);

use Studeo\IdentityDev\Tests\Support\ClassShape;
use Studeo\IdentityDev\Tests\Support\ForbiddenTerms;
use Studeo\IdentityDev\Tests\Support\LayerImports;
use Studeo\IdentityDev\Tests\Support\PackageFiles;

/**
 * The tracked files of the package, as path => text, leaving out the files that the rule under test does not read.
 *
 * @param  list<string>  $leaveOut  path prefixes
 * @return array<string, string>
 */
function trackedTexts(string $pathspec, array $leaveOut = []): array
{
    $root = dirname(__DIR__, 2);
    $files = [];

    foreach (PackageFiles::trackedOrFail($pathspec, $root) as $file) {
        if (! is_file($root.'/'.$file) || array_filter($leaveOut, fn (string $prefix): bool => str_starts_with($file, $prefix)) !== []) {
            continue;
        }

        $files[$file] = (string) file_get_contents($root.'/'.$file);
    }

    return $files;
}

it('respects the layering of the charter in every shipped file', function () {
    expect(LayerImports::check(trackedTexts('*.php', ['tests/', 'config/'])))->toBeEmpty();
});

it('refuses a folder that is not a layer of the charter', function () {
    expect(LayerImports::check(['InvalidFolder/Probe.php' => '<?php namespace Studeo\IdentityDev\InvalidFolder;']))->not->toBeEmpty();
});

it('enforces the imports of each layer, of this package and of Identity', function (string $layer, string $allowedOwn, string $forbiddenOwn, string $allowedIdentity, string $forbiddenIdentity) {
    $path = "{$layer}/Probe.php";
    $code = fn (string $import): string => "<?php\n\ndeclare(strict_types=1);\n\nnamespace Studeo\\IdentityDev\\".str_replace('/', '\\', $layer).";\n\nuse {$import};\n";

    expect(LayerImports::check([$path => $code('Studeo\\IdentityDev\\'.$allowedOwn)]))->toBeEmpty()
        ->and(LayerImports::check([$path => $code('Studeo\\IdentityDev\\'.$forbiddenOwn)]))->not->toBeEmpty()
        ->and(LayerImports::check([$path => $code('Studeo\\Identity\\'.$forbiddenIdentity)]))->not->toBeEmpty();

    if ($allowedIdentity !== '') {
        expect(LayerImports::check([$path => $code('Studeo\\Identity\\'.$allowedIdentity)]))->toBeEmpty();
    }
})->with([
    'Support' => ['Support', 'Support\\Probe', 'Http\\Probe', 'Support\\PublicAction', 'Actions\\Probe'],
    'Exceptions' => ['Exceptions', 'Exceptions\\Probe', 'Support\\Probe', '', 'Actions\\Probe'],
    'Http' => ['Http', 'Support\\Probe', 'Database\\Seeders\\Probe', '', 'Support\\PublicAction'],
    'Console' => ['Console', 'Support\\Probe', 'Http\\Probe', 'Support\\Tables', 'Models\\Role'],
    'Database/Seeders' => ['Database/Seeders', 'Support\\Probe', 'Http\\Probe', 'Actions\\Probe', 'Http\\Probe'],
    'Testing' => ['Testing', 'Support\\Probe', 'Http\\Probe', '', 'Actions\\Probe'],
]);

it('lets the layers that throw name an exception, and no other layer', function (string $layer, bool $allowed) {
    $code = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Studeo\\IdentityDev\\".str_replace('/', '\\', $layer).";\n\nuse Studeo\\IdentityDev\\Exceptions\\Probe;\n";

    expect(LayerImports::check(["{$layer}/Probe.php" => $code]) === [])->toBe($allowed);
})->with([
    'Support' => ['Support', false],
    'Http' => ['Http', true],
    'Console' => ['Console', true],
    'Database/Seeders' => ['Database/Seeders', true],
    'Testing' => ['Testing', true],
]);

it('refuses a name of the provider, a group import and a name in a string that no layer may hold', function (string $code) {
    expect(LayerImports::check(['Support/Probe.php' => $code]))->not->toBeEmpty();
})->with([
    'the provider' => ["<?php\n\nuse Studeo\\IdentityDev\\IdentityDevServiceProvider;\n"],
    'a group import' => ["<?php\n\nuse Studeo\\IdentityDev\\{Http\\Probe, Support\\Other};\n"],
    'an Identity group import' => ["<?php\n\nuse Studeo\\Identity\\{Actions\\Probe, Support\\Other};\n"],
    'a name in a string' => ["<?php\n\n\$probe = 'Studeo\\\\IdentityDev\\\\Http\\\\Probe';\n"],
    'an inline name' => ["<?php\n\n\$probe = new \\Studeo\\Identity\\Models\\User();\n"],
]);

it('lets a seeder name its own layer and the namespace of its own folder', function () {
    $code = "<?php\n\nnamespace Studeo\\IdentityDev\\Database\\Seeders;\n\nuse Studeo\\Identity\\Actions\\Probe;\nuse Studeo\\IdentityDev\\Support\\Other;\n";

    expect(LayerImports::check(['Database/Seeders/Probe.php' => $code]))->toBeEmpty();
});

it('lets a seeder name the seeders, the Support names and the models of Identity, and no policy or controller', function (string $name, bool $allowed) {
    $code = "<?php\n\nnamespace Studeo\\IdentityDev\\Database\\Seeders;\n\nuse Studeo\\Identity\\{$name};\n";

    expect(LayerImports::check(['Database/Seeders/Probe.php' => $code]) === [])->toBe($allowed);
})->with([
    'a seeder of Identity' => ['Database\\Seeders\\IdentityRolesSeeder', true],
    'a Support name of Identity' => ['Support\\AbilityCatalogue', true],
    'a model of Identity' => ['Models\\Role', true],
    'a policy of Identity' => ['Policies\\RoleAssignmentPolicy', false],
    'an Http class of Identity' => ['Http\\Probe', false],
]);

it('has no circular dependency in the layer table', function () {
    expect(LayerImports::detectCycles())->toBeEmpty();
});

it('imports nothing from the App namespace', function () {
    $violations = ForbiddenTerms::in(trackedTexts('*.php', ['tests/']), ['/(^|\s|\\\\)(use\s+)?\\\\?App\\\\/m']);

    expect($violations)->toBeEmpty()
        ->and(ForbiddenTerms::in(['Support/Probe.php' => "<?php\n\nuse App\\Models\\User;\n"], ['/(^|\s|\\\\)(use\s+)?\\\\?App\\\\/m']))->not->toBeEmpty();
});

it('maps the package namespace to the repository root and keeps every namespace below it', function () {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    expect($composer['autoload']['psr-4'] ?? null)->toBe(['Studeo\\IdentityDev\\' => '']);
    expect(ClassShape::violations(trackedTexts('*.php', ['tests/', 'config/'])))->toBeEmpty();
});

it('finds a namespace that is not below the package namespace', function () {
    $violations = ClassShape::violations(['Support/Probe.php' => "<?php\n\nnamespace App\\Support;\n\nfinal class Probe {}\n"]);

    expect(implode("\n", $violations))->toContain('namespace [App\\Support]');
});

it('keeps every class final except the provider, and static methods in final stateless classes', function () {
    expect(ClassShape::violations(trackedTexts('*.php', ['tests/', 'config/'])))->toBeEmpty();
});

it('finds a class that is not final, an abstract class and a static method or static state where the charter refuses them', function (string $path, string $code, string $expected) {
    $header = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Studeo\\IdentityDev\\Support;\n\n";

    expect(implode("\n", ClassShape::violations([$path => $header.$code])))->toContain($expected);
})->with([
    'a class that is not final' => ['Support/Probe.php', "class Probe {}\n", 'is not final'],
    'an abstract class' => ['Support/Probe.php', "abstract class Probe {}\n", 'is abstract'],
    'a second root file that is not final' => ['Other.php', "class Other {}\n", 'is not final'],
    'a static method in the provider' => ['IdentityDevServiceProvider.php', "class IdentityDevServiceProvider\n{\n    public static function make(): self\n    {\n        return new self;\n    }\n}\n", 'is not in a final class'],
    'a static property' => ['Support/Probe.php', "final class Probe\n{\n    private static ?array \$cache = null;\n}\n", 'static state'],
    'a static variable' => ['Support/Probe.php', "final class Probe\n{\n    public function count(): int\n    {\n        static \$count = 0;\n\n        return ++\$count;\n    }\n}\n", 'static state'],
    'a static method that reads a file' => ['Support/Probe.php', "final class Probe\n{\n    public static function read(): string\n    {\n        return (string) file_get_contents('a');\n    }\n}\n", 'calls [file_get_contents]'],
    'a static method that reads the clock' => ['Support/Probe.php', "final class Probe\n{\n    public static function at(): int\n    {\n        return \\time();\n    }\n}\n", 'calls [time]'],
    'a static method that uses Carbon' => ['Support/Probe.php', "final class Probe\n{\n    public static function at(): object\n    {\n        return Carbon::now();\n    }\n}\n", 'uses [Carbon]'],
    'a static method that reads the environment' => ['Support/Probe.php', "final class Probe\n{\n    public static function mode(): mixed\n    {\n        return env('A');\n    }\n}\n", 'calls [env]'],
    'a static method that makes a random string' => ['Support/Probe.php', "final class Probe\n{\n    public static function token(): string\n    {\n        return Str::random(8);\n    }\n}\n", 'makes a random string'],
    'a static method that starts a process' => ['Support/Probe.php', "final class Probe\n{\n    public static function run(): void\n    {\n        shell_exec('a');\n    }\n}\n", 'calls [shell_exec]'],
]);

it('lets the seeder be open, and no other file of its folder', function () {
    $header = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Studeo\\IdentityDev\\Database\\Seeders;\n\n";

    expect(ClassShape::violations(['Database/Seeders/IdentityDevSeeder.php' => $header."class IdentityDevSeeder {}\n"]))->toBeEmpty()
        ->and(implode("\n", ClassShape::violations(['Database/Seeders/Other.php' => $header."class Other {}\n"])))->toContain('is not final')
        ->and(implode("\n", ClassShape::violations(['Database/Seeders/IdentityDevSeeder.php' => $header."abstract class IdentityDevSeeder {}\n"])))->toContain('is abstract');
});

it('allows the provider to be open, a named constructor and a pure helper in a final class, and leaves closures and late static binding alone', function () {
    $header = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Studeo\\IdentityDev\\Support;\n\n";
    $helper = "final class Probe\n{\n    public static function make(): static\n    {\n        return new static;\n    }\n\n    public static function words(string \$text): array\n    {\n        return array_map(static fn (string \$word): string => strtolower(\$word), explode(' ', \$text));\n    }\n\n    public static function clock(Other \$other): int\n    {\n        return \$other::time() + Other::time() + \$other->time();\n    }\n\n    public function again(): array\n    {\n        \$closure = static function (): int {\n            return 1;\n        };\n\n        return [static::class, \$closure()];\n    }\n}\n";

    expect(ClassShape::violations(['Support/Probe.php' => $header.$helper]))->toBeEmpty()
        ->and(ClassShape::violations(['IdentityDevServiceProvider.php' => $header."class IdentityDevServiceProvider {}\n"]))->toBeEmpty();
});

it('contains no local paths, private file names or agent instructions in committed files', function () {
    $patterns = [
        '/\/'.'Users\//',
        '/\/'.'home\//',
        '/AGENTS'.'\.md/',
        '/CHARTER'.'\.md/',
        '/decisions'.'\.md/',
        '/KNOWN-ISSUES'.'\.md/',
        '/raw'.'run/',
        '/log'.'show/',
        '/report'.'check/',
    ];

    expect(ForbiddenTerms::in(trackedTexts('*', ['tests/Feature/PackageInvariantsTest.php']), $patterns))->toBeEmpty()
        ->and(ForbiddenTerms::in(['README.md' => 'see AGENTS'.'.md'], $patterns))->not->toBeEmpty();
});

it('has no tracked file of Identity that names this package', function () {
    $identity = dirname(__DIR__, 2).'/../Identity';

    $files = [];

    foreach (PackageFiles::trackedOrFail('*', $identity) as $file) {
        if (is_file($identity.'/'.$file)) {
            $files[$file] = (string) file_get_contents($identity.'/'.$file);
        }
    }

    expect($files)->toHaveKey('IdentityServiceProvider.php')
        ->and(ForbiddenTerms::in($files, ['/identity[-_ ]?dev/i']))->toBeEmpty();
})->skip(fn (): bool => ! is_dir(dirname(__DIR__, 2).'/../Identity/.git'), 'The folder of Identity next to this package is not a checkout of its own repository, so its tracked files cannot be listed.');

it('finds the name of this package in every spelling that a file of Identity could use', function (string $text) {
    expect(ForbiddenTerms::in(['composer.json' => $text], ['/identity[-_ ]?dev/i']))->not->toBeEmpty();
})->with([
    'the package name' => ['{"require-dev": {"studeo/identity-dev": "*"}}'],
    'the namespace' => ['use Studeo\\IdentityDev\\IdentityDevServiceProvider;'],
    'a snake case name' => ['$identity_dev = true;'],
]);

it('lets the console layer name the Support names of Identity, and no action, model or seeder', function (string $name, bool $allowed) {
    $code = "<?php\n\nnamespace Studeo\\IdentityDev\\Console;\n\nuse Studeo\\Identity\\{$name};\n";

    expect(LayerImports::check(['Console/Probe.php' => $code]) === [])->toBe($allowed);
})->with([
    'a Support name of Identity' => ['Support\\Tables', true],
    'an action of Identity' => ['Actions\\CreateAdminAction', false],
    'a model of Identity' => ['Models\\Role', false],
    'a seeder of Identity' => ['Database\\Seeders\\IdentityRolesSeeder', false],
]);
