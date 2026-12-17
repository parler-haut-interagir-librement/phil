<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * `{{ path }}`: a field, a column of the rows being repeated, or a variable, written escaped.
 *
 * @internal
 */
final readonly class Value implements Node
{
    public function __construct(
        public string $path,
        public int $line,
    ) {
    }
}
