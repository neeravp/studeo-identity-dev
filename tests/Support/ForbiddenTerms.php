<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

/**
 * Finds the files of a set whose text matches a pattern, for the rules that a text must not hold a local path, a private name, or the name of this package.
 */
final class ForbiddenTerms
{
    /**
     * @param  array<string, string>  $files  path => text
     * @param  list<string>  $patterns  regular expressions
     * @return list<string>
     */
    public static function in(array $files, array $patterns): array
    {
        $violations = [];

        foreach ($files as $path => $text) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    $violations[] = "{$path} matches {$pattern}";
                }
            }
        }

        return $violations;
    }
}
