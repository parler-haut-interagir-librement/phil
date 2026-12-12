<?php

declare(strict_types=1);

namespace Phil\Markup\Reader;

/**
 * Something a reader did not keep: the element, its path in the source — `body > div[2] > p[1]`, each element counted
 * among its siblings of the same name —, why, and what the source may have meant, when the reader can tell: for an
 * unknown anchor, the closest one the page names.
 */
final readonly class Loss
{
    public function __construct(
        public string $element,
        public string $path,
        public LossReason $reason,
        public ?string $suggestion = null,
    ) {
    }
}
