<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Node;

use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Rectangle;

/**
 * A node of text, in Markdown.
 */
final readonly class TextNode extends Node
{
    public const string TYPE = 'text';

    /**
     * The fields of the format proper to the type, besides those of every node.
     *
     * @var list<string>
     */
    public const array FIELDS = ['text'];

    /**
     * @param array<int|string, mixed> $extra
     */
    public function __construct(
        string $id,
        Rectangle $box,
        public string $text,
        ?Color $color = null,
        array $extra = [],
    ) {
        parent::__construct($id, $box, $color, $extra);
    }

    public function withText(string $text): self
    {
        return clone($this, ['text' => $text]);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    protected function ownFields(): array
    {
        return ['text' => $this->text];
    }
}
