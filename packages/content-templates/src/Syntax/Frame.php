<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

/**
 * A block being read: what it holds so far, and whether its `{{else}}` was met.
 *
 * @internal
 */
final class Frame
{
    /** @var list<Node> */
    public array $body = [];

    /** @var list<Node> */
    public array $otherwise = [];

    public bool $inElse = false;

    /**
     * @param string $kind `if`, `unless` or `each`
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $path,
        public readonly int $line,
    ) {
    }

    public function add(Node $node): void
    {
        if ($this->inElse) {
            $this->otherwise[] = $node;
        } else {
            $this->body[] = $node;
        }
    }
}
