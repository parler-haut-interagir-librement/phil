<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

/**
 * A page rendered, with the results of its checks.
 */
final readonly class PreviewResult
{
    /**
     * @param ?list<CheckResult> $checks what the checks found, or null when none ran
     */
    public function __construct(
        public PreviewPage $page,
        public ?array $checks,
    ) {
    }
}
