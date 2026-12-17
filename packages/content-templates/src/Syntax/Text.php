<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * Text of the body, written as it is.
 *
 * @internal
 */
final readonly class Text implements Node
{
    public function __construct(
        public string $text,
    ) {
    }
}
