<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Node;

use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Rectangle;

/**
 * A node of a type this version of the format does not define, from a later version or another application: kept
 * with its fields, and written back as it was read.
 */
final readonly class UnknownNode extends Node
{
    private const array KNOWN = [TextNode::TYPE, FileNode::TYPE, LinkNode::TYPE, GroupNode::TYPE];

    /**
     * @param array<int|string, mixed> $extra every field beyond the common ones
     *
     * @throws InvalidCanvas when the type is empty or one the format defines
     */
    public function __construct(
        private string $type,
        string $id,
        Rectangle $box,
        ?Color $color = null,
        array $extra = [],
    ) {
        if ('' === $type || \in_array($type, self::KNOWN, true)) {
            throw InvalidCanvas::at('type', \sprintf('"%s" is not the type of an unknown node', $type));
        }

        parent::__construct($id, $box, $color, $extra);
    }

    public function type(): string
    {
        return $this->type;
    }

    protected function ownFields(): array
    {
        return [];
    }
}
