<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use PhpToken;

/**
 * The shape rules of charter section 1 for the shipped files: a namespace of the package, a class that is `final` (the provider at the root and the seeder are the
 * two exceptions), and a static method only in a final class, with no static state and no file, process, clock, environment or random input or output.
 */
final class ClassShape
{
    /**
     * The files whose class is open: the provider (a test provider replaces a part) and the seeder (a host extends it).
     */
    private const array OPEN_FILES = ['IdentityDevServiceProvider.php', 'Database/Seeders/IdentityDevSeeder.php'];

    private const string NAMESPACE_ROOT = 'Studeo\\IdentityDev';

    private const array FUNCTIONS = [
        'file_get_contents', 'file_put_contents', 'fopen', 'fwrite', 'fread', 'file', 'readfile', 'unlink', 'mkdir', 'rmdir', 'touch', 'rename', 'copy', 'tempnam',
        'file_exists', 'is_file', 'is_dir', 'glob', 'scandir',
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen',
        'time', 'date', 'gmdate', 'mktime', 'strtotime', 'microtime', 'hrtime', 'now', 'today',
        'getenv', 'env', 'putenv',
        'rand', 'mt_rand', 'random_int', 'random_bytes', 'uniqid', 'shuffle', 'array_rand', 'lcg_value',
    ];

    private const array CLASSES = ['Carbon', 'CarbonImmutable', 'DateTime', 'DateTimeImmutable', 'Date', 'File', 'Storage', 'Process'];

    private const array RANDOM_STR = ['random', 'uuid', 'ulid', 'password', 'orderedUuid'];

    private const array MODIFIERS = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_FINAL, T_ABSTRACT, T_READONLY];

    /**
     * @param  array<string, string>  $files  path => source of the shipped files
     * @return list<string>
     */
    public static function violations(array $files): array
    {
        $violations = [];

        foreach ($files as $path => $source) {
            $tokens = self::tokens($source);

            foreach ([...self::namespaceProblems($path, $source), ...self::classProblems($path, $tokens), ...self::staticProblems($path, $tokens)] as $problem) {
                $violations[] = $problem;
            }
        }

        return $violations;
    }

    /**
     * @return list<PhpToken>
     */
    private static function tokens(string $source): array
    {
        return array_values(array_filter(
            PhpToken::tokenize($source),
            fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
    }

    /**
     * @return list<string>
     */
    private static function namespaceProblems(string $path, string $source): array
    {
        if (preg_match('/^namespace\s+([^;]+);/m', $source, $match) !== 1) {
            return [];
        }

        $namespace = trim($match[1]);

        return $namespace === self::NAMESPACE_ROOT || str_starts_with($namespace, self::NAMESPACE_ROOT.'\\') ? [] : ["{$path}: namespace [{$namespace}] is not below ".self::NAMESPACE_ROOT];
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<string>
     */
    private static function classProblems(string $path, array $tokens): array
    {
        $problems = [];

        foreach (array_keys($tokens) as $at) {
            if (! self::isClassDeclaration($tokens, $at)) {
                continue;
            }

            $modifiers = self::modifiersBefore($tokens, $at);
            $name = $tokens[$at + 1]->text;

            if (in_array(T_ABSTRACT, $modifiers, true)) {
                $problems[] = "{$path}: class [{$name}] is abstract";
            } elseif (! in_array(T_FINAL, $modifiers, true) && ! in_array($path, self::OPEN_FILES, true)) {
                $problems[] = "{$path}: class [{$name}] is not final";
            }
        }

        return $problems;
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function isClassDeclaration(array $tokens, int $at): bool
    {
        return $tokens[$at]->is(T_CLASS) && isset($tokens[$at + 1]) && $tokens[$at + 1]->is(T_STRING);
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<int>
     */
    private static function modifiersBefore(array $tokens, int $at): array
    {
        $found = [];

        for ($back = $at - 1; $back >= 0 && $tokens[$back]->is(self::MODIFIERS); $back--) {
            $found[] = $tokens[$back]->id;
        }

        return $found;
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<string>
     */
    private static function staticProblems(string $path, array $tokens): array
    {
        $problems = [];
        $finalFile = ! in_array($path, self::OPEN_FILES, true) && self::allClassesFinal($tokens);

        foreach (array_keys($tokens) as $at) {
            $kind = self::staticKind($tokens, $at);

            if ($kind === 'state') {
                $problems[] = "{$path}: static state at the token [".$tokens[$at]->line.']';
            } elseif ($kind === 'method') {
                $problems = [...$problems, ...self::methodProblems($path, $tokens, $at, $finalFile)];
            }
        }

        return $problems;
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function allClassesFinal(array $tokens): bool
    {
        foreach (array_keys($tokens) as $at) {
            if (self::isClassDeclaration($tokens, $at) && ! in_array(T_FINAL, self::modifiersBefore($tokens, $at), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * 'method' for a static method, 'state' for a static property or variable, null for a closure, `static::`, `new static` or a return type.
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function staticKind(array $tokens, int $at): ?string
    {
        if (! $tokens[$at]->is(T_STATIC) || ($tokens[$at - 1] ?? null)?->is(T_NEW) || ! isset($tokens[$at + 1]) || $tokens[$at + 1]->is([T_DOUBLE_COLON, T_FN])) {
            return null;
        }

        $next = $at + 1;

        while (isset($tokens[$next]) && ! $tokens[$next]->is([T_FUNCTION, T_VARIABLE, ';', '=', '{', '('])) {
            $next++;
        }

        if (! isset($tokens[$next])) {
            return null;
        }

        return match (true) {
            $tokens[$next]->is(T_VARIABLE) => 'state',
            $tokens[$next]->is(T_FUNCTION) => self::functionName($tokens, $next) === null ? null : 'method',
            default => null,
        };
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function functionName(array $tokens, int $function): ?string
    {
        $at = $function + 1;

        if (isset($tokens[$at]) && $tokens[$at]->is('&')) {
            $at++;
        }

        return isset($tokens[$at]) && $tokens[$at]->is(T_STRING) ? $tokens[$at]->text : null;
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<string>
     */
    private static function methodProblems(string $path, array $tokens, int $static, bool $finalFile): array
    {
        $function = $static;

        while (! $tokens[$function]->is(T_FUNCTION)) {
            $function++;
        }

        $name = (string) self::functionName($tokens, $function);
        $problems = $finalFile ? [] : ["{$path}: static method [{$name}] is not in a final class"];

        foreach (self::bodyOf($tokens, $function) as $reason) {
            $problems[] = "{$path}: static method [{$name}] {$reason}";
        }

        return $problems;
    }

    /**
     * The reasons that the body of the function that starts at the token holds input or output that a static method may not have.
     *
     * @param  list<PhpToken>  $tokens
     * @return list<string>
     */
    private static function bodyOf(array $tokens, int $function): array
    {
        $reasons = [];
        $body = self::bodyTokens($tokens, $function);

        foreach (array_keys($body) as $at) {
            $reason = self::reasonFor($body, $at);

            if ($reason !== null) {
                $reasons[] = $reason;
            }
        }

        return $reasons;
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @return list<PhpToken>
     */
    private static function bodyTokens(array $tokens, int $function): array
    {
        $open = $function;

        while (isset($tokens[$open]) && ! $tokens[$open]->is(['{', ';'])) {
            $open++;
        }

        if (! isset($tokens[$open]) || $tokens[$open]->is(';')) {
            return [];
        }

        $depth = 0;
        $body = [];

        for ($at = $open; isset($tokens[$at]); $at++) {
            $depth += self::braceStep($tokens[$at]);
            $body[] = $tokens[$at];

            if ($depth === 0) {
                break;
            }
        }

        return $body;
    }

    private static function braceStep(PhpToken $token): int
    {
        return match (true) {
            $token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
            $token->is('}') => -1,
            default => 0,
        };
    }

    /**
     * @param  list<PhpToken>  $body
     */
    private static function reasonFor(array $body, int $at): ?string
    {
        $token = $body[$at];

        if (! $token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED])) {
            return null;
        }

        $name = ltrim($token->text, '\\');
        $last = substr($name, (int) strrpos('\\'.$name, '\\'));
        $previous = $body[$at - 1] ?? null;
        $next = $body[$at + 1] ?? null;

        return match (true) {
            in_array($last, self::CLASSES, true) => "uses [{$last}], which reads the clock, a file or a process",
            $last === 'Str' && $next?->is(T_DOUBLE_COLON) && isset($body[$at + 2]) && in_array($body[$at + 2]->text, self::RANDOM_STR, true) => 'makes a random string',
            self::isFunctionCall($name, $previous, $next) => "calls [{$name}], which does input or output",
            default => null,
        };
    }

    private static function isFunctionCall(string $name, ?PhpToken $previous, ?PhpToken $next): bool
    {
        return in_array($name, self::FUNCTIONS, true) && $next?->is('(') === true && ! $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, T_FUNCTION]);
    }
}
