<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * A text in the data of a UJO block, parsed in the syntax of the templates.
 *
 * @internal
 */
final readonly class UjoText
{
    /**
     * @param list<Node> $nodes
     */
    public function __construct(
        public array $nodes,
    ) {
    }
}
