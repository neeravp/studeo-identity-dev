<?php

declare(strict_types=1);

use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\ServiceProvider;
use Studeo\IdentityDev\Console\PreviewLinkCommand;
use Studeo\IdentityDev\Console\SanitizeCommand;
use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder;
use Studeo\IdentityDev\Http\StampPasswordConfirmation;
use Studeo\IdentityDev\IdentityDevServiceProvider;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\LocalDatabaseHost;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Support\ReservedUsers;
use Studeo\IdentityDev\Support\SeededUser;
use Studeo\IdentityDev\Tests\Support\PackageFiles;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Symfony\Component\HttpFoundation\Response;

const DOCS_TRUTH_FILES = ['README.md', 'SPEC.md', 'API.md', 'DESIGN.md', 'CHANGELOG.md'];

function docsTruthText(string $file): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$file);
}

/**
 * @return array<string, string> the five documents by file name
 */
function docsTruthTexts(): array
{
    return array_combine(DOCS_TRUTH_FILES, array_map(docsTruthText(...), DOCS_TRUTH_FILES));
}

/**
 * The text between a `## ` heading that starts with the given words and the next heading of the same level.
 */
function docsTruthSection(string $file, string $heading): string
{
    $parts = preg_split('/^## /m', docsTruthText($file)) ?: [];
    $section = array_values(array_filter($parts, fn (string $part): bool => str_starts_with($part, $heading)))[0] ?? '';

    expect($section)->not->toBe('', "{$file} has no section {$heading}");

    return $section;
}

/**
 * The code of the fenced block of a language in a section, counted from zero.
 */
function docsTruthBlock(string $file, string $heading, string $language, int $index = 0): string
{
    preg_match_all('/^```'.$language.'\n(.*?)\n```$/ms', docsTruthSection($file, $heading), $found);

    expect(array_key_exists($index, $found[1]))->toBeTrue("{$file}, {$heading}: no {$language} block number {$index}");

    return $found[1][$index];
}

/**
 * @return list<string> the name of every class, trait and enum of the shipped files, from the folders of the namespace
 */
function docsTruthClasses(): array
{
    $classes = [];

    foreach (PackageFiles::trackedOrFail('*.php') as $file) {
        if (str_starts_with($file, 'tests/') || str_starts_with($file, 'config/') || $file === 'check.php') {
            continue;
        }

        $classes[] = 'Studeo\\IdentityDev\\'.str_replace('/', '\\', substr($file, 0, -4));
    }

    return $classes;
}

/**
 * @return ReflectionClass<object>
 */
function docsTruthReflect(string $name): ReflectionClass
{
    if (! class_exists($name) && ! trait_exists($name) && ! enum_exists($name) && ! interface_exists($name)) {
        throw new RuntimeException("The documents name {$name}, which does not exist");
    }

    return new ReflectionClass($name);
}

function docsTruthExists(string $name): bool
{
    return class_exists($name) || trait_exists($name) || enum_exists($name) || interface_exists($name);
}

/**
 * The classes that the lines of API.md name, found by their short name; a line that names a class gives the subject of its other names.
 *
 * @return list<string> what does not match: a class, a method with its parameters, or a constant that the code does not have
 */
function docsTruthApiMismatches(): array
{
    $byShortName = [];

    foreach (docsTruthClasses() as $class) {
        $byShortName[docsTruthReflect($class)->getShortName()] = $class;
    }

    $mismatches = [];

    foreach (explode("\n", docsTruthText('API.md')) as $line) {
        if (! str_starts_with($line, '- ')) {
            continue;
        }

        preg_match_all('/`([^`]+)`/', $line, $tokens);
        $subject = null;

        foreach ($tokens[1] as $token) {
            if (preg_match('/^Studeo\\\\IdentityDev\\\\[A-Za-z\\\\]+$/', $token) === 1) {
                if (is_dir(dirname(__DIR__, 2).'/'.str_replace('\\', '/', substr($token, strlen('Studeo\\IdentityDev\\'))))) {
                    continue;
                }

                docsTruthExists($token) ? $subject = $token : $mismatches[] = "no class {$token}";

                continue;
            }

            if (preg_match('/^([A-Za-z]+)::([A-Za-z_]+)(\(\))?$/', $token, $match) === 1) {
                $class = $byShortName[$match[1]] ?? null;
                $class !== null && docsTruthHasMember($class, $match[2], $match[3] ?? '') ? null : $mismatches[] = "no member {$token}";

                continue;
            }

            if (preg_match('/^([a-z][A-Za-z]*)\((.*?)\)(?:: .+)?$/', $token, $match) === 1) {
                $subject !== null && docsTruthHasMethod($subject, $match[1], $match[2]) ? null : $mismatches[] = "no method {$token} on ".($subject ?? 'no class');

                continue;
            }

            if (preg_match('/^[A-Z][A-Z_]+$/', $token) === 1) {
                $subject !== null && docsTruthHasMember($subject, $token, '') ? null : $mismatches[] = "no constant {$token} on ".($subject ?? 'no class');
            }
        }
    }

    return $mismatches;
}

function docsTruthHasMember(string $class, string $name, string $call): bool
{
    $reflection = docsTruthReflect($class);

    return $call === '()' ? docsTruthHasMethod($class, $name, null) : $reflection->hasConstant($name);
}

/**
 * A method that is not private and, when the document shows its parameters, with the same parameter names in the same order.
 */
function docsTruthHasMethod(string $class, string $name, ?string $shown): bool
{
    $reflection = docsTruthReflect($class);

    if (! $reflection->hasMethod($name) || $reflection->getMethod($name)->isPrivate()) {
        return false;
    }

    if ($shown === null) {
        return true;
    }

    preg_match_all('/\$([A-Za-z]+)/', $shown, $names);

    return $names[1] === array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), $reflection->getMethod($name)->getParameters());
}

it('names only classes that exist, and every exception it names is one of the package', function () {
    $mentioned = [];
    $exceptions = [];

    foreach (docsTruthTexts() as $text) {
        preg_match_all('/Studeo\\\\IdentityDev\\\\[A-Za-z\\\\]+/', $text, $classes);
        preg_match_all('/\b[A-Z][A-Za-z]+Exception\b/', $text, $names);
        $mentioned = [...$mentioned, ...$classes[0]];
        $exceptions = [...$exceptions, ...$names[0]];
    }

    $shipped = array_map(fn (string $class): string => docsTruthReflect($class)->getShortName(), docsTruthClasses());

    expect($mentioned)->not->toBeEmpty()
        ->and(array_values(array_filter(array_unique($mentioned), fn (string $class): bool => ! docsTruthExists($class) && ! is_dir(dirname(__DIR__, 2).'/'.str_replace('\\', '/', substr($class, strlen('Studeo\\IdentityDev\\')))))))->toBe([])
        ->and($exceptions)->not->toBeEmpty()
        ->and(array_values(array_diff(array_unique($exceptions), $shipped)))->toBe([]);
});

it('names in API every class, trait and enum of the package', function () {
    $api = docsTruthText('API.md');
    $unnamed = array_values(array_filter(
        docsTruthClasses(),
        fn (string $class): bool => preg_match('/\b'.preg_quote(docsTruthReflect($class)->getShortName(), '/').'\b/', $api) !== 1,
    ));

    expect($unnamed)->toBe([]);
});

it('names in API only methods, constants and parameters that the classes have', function () {
    expect(docsTruthApiMismatches())->toBe([]);
});

it('tells a method, a constant and a parameter list of a class from one that it does not have', function (string $class, string $name, ?string $shown, bool $found) {
    expect(docsTruthHasMethod($class, $name, $shown))->toBe($found);
})->with([
    'a method' => [IdentityDevSeeder::class, 'users', '', true],
    'a method with its parameters' => [SeededUser::class, 'withRoles', 'string ...$slugs', true],
    'a parameter that was renamed' => [SeededUser::class, 'withRoles', 'string ...$roles', false],
    'a name the code does not have' => [IdentityDevSeeder::class, 'usersOfTheHost', null, false],
    'a method that is private' => [LocalDatabaseHost::class, 'hostsOf', null, false],
    'the afterSeed hook' => [IdentityDevSeeder::class, 'afterSeed', '', true],
]);

it('names in the documents the configuration keys that the provider sets, and no other', function () {
    $texts = docsTruthTexts();
    $documented = [];

    foreach ($texts as $text) {
        preg_match_all('/`((?:identity|fortify)\.[a-z_.]+)`/', $text, $found);
        $documented = [...$documented, ...$found[1]];
    }

    $documented = array_values(array_unique($documented));
    preg_match_all('/`(identity\.[a-z_.]+)`/', docsTruthSection('SPEC.md', 'Second factor'), $relaxed);

    app()->instance('env', 'local');
    config(['app.debug' => true]);
    $sentinels = array_map(fn (): string => 'untouched', Arr::dot(config('identity')));
    config(array_combine(array_map(fn (string $key): string => "identity.{$key}", array_keys($sentinels)), $sentinels));
    $before = Arr::dot(config()->all());
    app()->register(IdentityDevServiceProvider::class);
    $after = Arr::dot(config()->all());
    $changed = array_keys(array_filter($after, fn (mixed $value, string $key): bool => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
    sort($changed);
    $relaxedKeys = array_values(array_unique($relaxed[1]));
    sort($relaxedKeys);

    expect($relaxedKeys)->not->toBeEmpty()
        ->and($changed)->toBe($relaxedKeys)
        ->and(array_values(array_filter($documented, fn (string $key): bool => ! Arr::has(config()->all(), $key))))->toBe([])
        ->and(array_values(array_filter($documented, fn (string $key): bool => str_starts_with($key, 'identity.') && ! in_array($key, $changed, true))))->toBe([]);
});

it('has no discovered provider, no published file, and only preview configuration defaults', function () {
    $composer = json_decode(docsTruthText('composer.json'), true, 512, JSON_THROW_ON_ERROR);
    $devProvider = (string) file_get_contents(dirname(__DIR__, 2).'/IdentityDevServiceProvider.php');
    $previewProvider = (string) file_get_contents(dirname(__DIR__, 2).'/IdentityPreviewServiceProvider.php');
    /** @var array<string, mixed> $configDefaults */
    $configDefaults = require dirname(__DIR__, 2).'/config/identity-dev.php';
    $previewDefaults = is_array($configDefaults['preview'] ?? null) ? $configDefaults['preview'] : [];

    expect(docsTruthText('README.md'))->toContain('local mode has no configuration file')
        ->and(PackageFiles::scan(dirname(__DIR__, 2), 'config/*'))->toBe(['config/identity-dev.php'])
        ->and(array_keys($configDefaults))->toBe(['preview'])
        ->and(array_keys($previewDefaults))->toBe(['secret', 'host'])
        ->and($composer['extra']['laravel']['providers'] ?? null)->toBeNull()
        ->and($devProvider)->not->toContain('mergeConfigFrom')
        ->and($devProvider)->not->toContain('->publishes(')
        ->and($previewProvider)->not->toContain('->publishes(');
});

it('names the session key that the password confirmation writes', function () {
    preg_match_all('/`(auth\.[a-z_]+)`/', docsTruthSection('SPEC.md', 'Password confirmation'), $found);

    $request = Request::create('/');
    $request->setLaravelSession(app('session')->driver());
    (new StampPasswordConfirmation)->handle($request, fn (): Response => new Response);

    expect(array_values(array_unique($found[1])))->not->toBeEmpty()
        ->and(array_keys(Arr::dot($request->session()->all())))->toBe(array_values(array_unique($found[1])));
});

it('shows an installation block that works: the package, the line for Composer and a registration that only `local` runs', function () {
    $composer = json_decode(docsTruthText('composer.json'), true, 512, JSON_THROW_ON_ERROR);
    $installation = docsTruthSection('README.md', 'Installation');
    $block = docsTruthBlock('README.md', 'Installation', 'php');

    expect($installation)->toMatch('/^composer require --dev '.preg_quote($composer['name'], '/').':\^\d+\.\d+$/m');

    $host = fn (): ServiceProvider => eval('return new class(app()) extends \Illuminate\Support\ServiceProvider {'.$block.'};');

    app()->instance('env', 'testing');
    $host()->register();
    expect(app()->getProviders(IdentityDevServiceProvider::class))->toBe([]);

    app()->instance('env', 'local');
    $host()->register();
    expect(app()->getProviders(IdentityDevServiceProvider::class))->toHaveCount(1);
});

it('shows a client preview registration block that registers the preview provider only in `preview`', function () {
    $block = docsTruthBlock('README.md', 'Client preview', 'php');

    $host = fn (): ServiceProvider => eval('return new class(app()) extends \Illuminate\Support\ServiceProvider {'.$block.'};');

    app()->instance('env', 'production');
    $host()->register();
    expect(app()->getProviders(IdentityPreviewServiceProvider::class))->toBe([]);

    app()->instance('env', 'preview');
    $host()->register();
    expect(app()->getProviders(IdentityPreviewServiceProvider::class))->toHaveCount(1);
});

it('shows a seeder block that calls a seeder of the package, only in `local`, and an example that extends it', function () {
    $block = docsTruthBlock('README.md', 'The seeder', 'php');
    preg_match('/\\\\(Studeo\\\\IdentityDev\\\\[A-Za-z\\\\]+)::class/', $block, $called);

    expect($block)->toContain("environment('local')")
        ->and(is_subclass_of($called[1] ?? '', Seeder::class))->toBeTrue();

    $example = docsTruthBlock('README.md', 'The seeder', 'php', 1);
    eval('use Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder; use Studeo\IdentityDev\Support\SeededUser; '.$example);
    $seeder = docsTruthReflect('AppDevSeeder');
    $parent = $seeder->getParentClass();
    $users = $seeder->getMethod('users')->invoke(app('AppDevSeeder'));

    expect($parent === false ? '' : $parent->getName())->toBe(IdentityDevSeeder::class)
        ->and(end($users)->email())->toBe('editor@'.SeededUser::DOMAIN)
        ->and(count($users))->toBeGreaterThan(1);
});

it('shows a test example that uses a trait of the package with a method it has', function () {
    $block = docsTruthBlock('README.md', 'In your tests', 'php');
    preg_match('/use (Studeo\\\\IdentityDev\\\\[A-Za-z\\\\]+);/', $block, $trait);
    preg_match('/->(actingAs[A-Za-z]+)\(/', $block, $method);

    expect(trait_exists($trait[1] ?? ''))->toBeTrue()
        ->and(method_exists($trait[1] ?? '', $method[1] ?? ''))->toBeTrue();
});

it('names the routes and the commands that the providers register', function () {
    RestrictionProbe::registerInLocal();
    $router = app(Router::class);
    $router->getRoutes()->refreshNameLookups();
    $routes = array_values(array_filter($router->getRoutes()->getRoutes(), fn (Route $route): bool => str_starts_with((string) $route->getName(), 'identity-dev.')));
    $actual = array_map(fn (Route $route): string => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri().' '.$route->getName(), $routes);
    sort($actual);
    $spec = docsTruthSection('SPEC.md', 'The toolbar');
    preg_match_all('/`(GET|POST) (identity-dev\/[a-z]+)/', $spec, $verbs);
    preg_match_all('/`(identity-dev\.[a-z]+)`/', $spec, $names);
    $documented = array_map(fn (string $method, string $path): string => "{$method} {$path}", $verbs[1], $verbs[2]);
    sort($documented);
    $names = array_values(array_unique($names[1]));
    $actualNames = array_map(fn (string $line): string => explode(' ', $line)[2], $actual);
    sort($names);
    sort($actualNames);
    $sanitizeCommand = (new ReflectionClass(SanitizeCommand::class))->getDefaultProperties()['signature'];
    $previewLinkCommand = (new ReflectionClass(PreviewLinkCommand::class))->getDefaultProperties()['signature'];
    $expectedCommands = [explode(' ', $previewLinkCommand)[0], explode(' ', $sanitizeCommand)[0]];
    sort($expectedCommands);
    $spoken = [];

    foreach (docsTruthTexts() as $text) {
        preg_match_all('/\bidentity-dev:[a-z-]+/', $text, $found);
        $spoken = [...$spoken, ...$found[0]];
    }

    $spoken = array_values(array_unique($spoken));
    sort($spoken);

    expect($documented)->toBe(array_map(fn (string $line): string => implode(' ', array_slice(explode(' ', $line), 0, 2)), $actual))
        ->and($names)->toBe($actualNames)
        ->and($sanitizeCommand)->toContain('identity-dev:sanitize')->toContain('--dry-run')
        ->and($previewLinkCommand)->toContain('identity-dev:preview-link')->toContain('--expires=1d')
        ->and($spoken)->toBe($expectedCommands);
});

it('writes in words the two limits that the toolbar has', function () {
    $words = [ReservedUsers::LIMIT => 'twenty', ReservedUsers::TERM_LENGTH => 'sixty-four'];

    expect($words)->toBe([20 => 'twenty', 64 => 'sixty-four'])
        ->and(docsTruthText('README.md'))->toContain('up to twenty')
        ->and(docsTruthText('SPEC.md'))->toContain('up to twenty')->toContain('cut at sixty-four characters')->toContain('at most sixty-four characters');
});

it('names the reserved domain of the code and no other domain', function () {
    $domains = [];

    foreach (docsTruthTexts() as $text) {
        preg_match_all('/@?\b([a-z][a-z-]*\.test)\b/', $text, $found);
        $domains = [...$domains, ...$found[1]];
    }

    expect(array_values(array_unique($domains)))->toBe([SeededUser::DOMAIN]);
});

it('keeps no sentence of the time when the package was being built', function (string $phrase) {
    $files = array_keys(array_filter(docsTruthTexts(), fn (string $text): bool => str_contains($text, $phrase)));

    expect($files)->toBe([]);
})->with(['step by step', 'built step', 'Today there is', 'What exists', 'as they are built', 'written by the step', 'Status: in development']);

it('names in the documents the preview configuration keys and environment variables of config/identity-dev.php, and no other', function () {
    $configPath = dirname(__DIR__, 2).'/config/identity-dev.php';
    /** @var array<string, mixed> $defaults */
    $defaults = require $configPath;
    $actualKeys = array_keys(Arr::dot($defaults));
    sort($actualKeys);

    preg_match_all("/env\('([A-Z0-9_]+)'\)/", (string) file_get_contents($configPath), $envMatches);
    $actualEnvVars = array_values(array_unique($envMatches[1]));
    sort($actualEnvVars);

    $documentedKeys = [];
    $documentedEnvVars = [];

    foreach (docsTruthTexts() as $text) {
        preg_match_all('/`(preview\.[a-z_]+)`/', $text, $keys);
        preg_match_all('/\b(IDENTITY_DEV_[A-Z0-9_]+)\b/', $text, $vars);
        $documentedKeys = [...$documentedKeys, ...$keys[1]];
        $documentedEnvVars = [...$documentedEnvVars, ...$vars[1]];
    }

    $documentedKeys = array_values(array_unique($documentedKeys));
    $documentedEnvVars = array_values(array_unique($documentedEnvVars));
    sort($documentedKeys);
    sort($documentedEnvVars);

    $readmePreview = docsTruthSection('README.md', 'Client preview');
    $specPreview = docsTruthSection('SPEC.md', 'Client preview');

    expect($actualKeys)->toBe(['preview.host', 'preview.secret'])
        ->and($actualEnvVars)->toBe(['IDENTITY_DEV_PREVIEW_HOST', 'IDENTITY_DEV_PREVIEW_SECRET'])
        ->and($documentedKeys)->toBe($actualKeys)
        ->and($documentedEnvVars)->toBe($actualEnvVars);

    foreach ($actualKeys as $key) {
        expect($readmePreview)->toContain("`{$key}`")
            ->and($specPreview)->toContain("`{$key}`");
    }

    foreach ($actualEnvVars as $envVar) {
        expect($readmePreview)->toContain("`{$envVar}`")
            ->and($specPreview)->toContain("`{$envVar}`");
    }
});

it('names the preview routes, preview-link options, preview cookie names, and preview limits that the code enforces', function () {
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'identity-dev.preview.secret' => str_repeat('s', PreviewConfig::MIN_SECRET_LENGTH),
        'identity-dev.preview.host' => 'preview.example.com',
    ]);
    app()->register(IdentityPreviewServiceProvider::class);

    $router = app(Router::class);
    $router->getRoutes()->refreshNameLookups();
    $routes = array_values(array_filter(
        $router->getRoutes()->getRoutes(),
        fn (Route $route): bool => str_starts_with((string) $route->getName(), 'identity-dev.'),
    ));
    $actual = array_map(
        fn (Route $route): string => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri().' '.$route->getName(),
        $routes,
    );
    sort($actual);

    $specPreview = docsTruthSection('SPEC.md', 'Client preview');
    preg_match_all('/`(GET|POST) (identity-dev\/[a-z]+)`/', $specPreview, $verbs);
    preg_match_all('/`(identity-dev\.[a-z.]+)`/', $specPreview, $names);

    $documentedRoutes = array_map(fn (string $method, string $path): string => "{$method} {$path}", $verbs[1], $verbs[2]);
    sort($documentedRoutes);
    $documentedNames = array_values(array_unique($names[1]));
    sort($documentedNames);

    $actualRoutes = array_map(fn (string $line): string => implode(' ', array_slice(explode(' ', $line), 0, 2)), $actual);
    $actualNames = array_map(fn (string $line): string => explode(' ', $line)[2], $actual);
    sort($actualRoutes);
    sort($actualNames);

    $readmePreview = docsTruthSection('README.md', 'Client preview');
    $afterSeed = (new ReflectionClass(IdentityDevSeeder::class))->getMethod('afterSeed');

    expect([PreviewConfig::MIN_SECRET_LENGTH, PreviewConfig::MIN_EXPIRY_DAYS, PreviewConfig::MAX_EXPIRY_DAYS])->toBe([32, 1, 3])
        ->and($documentedRoutes)->toBe($actualRoutes)
        ->and($documentedNames)->toBe($actualNames)
        ->and($readmePreview)->toContain('identity-dev:preview-link --expires=1d')
        ->and($readmePreview)->toContain('thirty-two')
        ->and($readmePreview)->toContain('one to three days')
        ->and($specPreview)->toContain('--expires=1d')
        ->and($specPreview)->toContain('--expires=2d')
        ->and($specPreview)->toContain('--expires=3d')
        ->and($specPreview)->toContain('thirty-two')
        ->and($specPreview)->toContain('one to three days')
        ->and($specPreview)->toContain('three-day')
        ->and($specPreview)->toContain('`PreviewGate::HTTPS_COOKIE_NAME`')
        ->and($specPreview)->toContain('`PreviewGate::HTTP_COOKIE_NAME`')
        ->and($specPreview)->toContain(PreviewGate::HTTPS_COOKIE_NAME)
        ->and($specPreview)->toContain(PreviewGate::HTTP_COOKIE_NAME)
        ->and($afterSeed->isProtected())->toBeTrue()
        ->and($afterSeed->getNumberOfParameters())->toBe(0)
        ->and(docsTruthText('README.md'))->toContain('afterSeed()')
        ->and(docsTruthText('SPEC.md'))->toContain('afterSeed(): void')
        ->and(docsTruthText('API.md'))->toContain('afterSeed(): void');
});
