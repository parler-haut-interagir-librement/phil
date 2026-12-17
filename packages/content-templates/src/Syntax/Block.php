<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * `{{#if path}}`, `{{#unless path}}` or `{{#each path}}`, with what it holds and what follows its `{{else}}`.
 *
 * @internal
 */
final readonly class Block implements Node
{
    /**
     * @param string     $kind      `if`, `unless` or `each`
     * @param list<Node> $body
     * @param list<Node> $otherwise
     */
    public function __construct(
        public string $kind,
        public string $path,
        public int $line,
        public array $body,
        public array $otherwise,
    ) {
    }
}
