<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * What the sanitising command changed, or would change in a dry run: a count for each kind of thing, and the things it could not touch.
 */
final readonly class SanitizeReport
{
    /**
     * @param  array<string, int>  $counts  the label of each kind of change and how many it covers
     * @param  list<string>  $notices  what it did not touch, and why
     */
    public function __construct(
        public array $counts,
        public array $notices,
    ) {}
}
