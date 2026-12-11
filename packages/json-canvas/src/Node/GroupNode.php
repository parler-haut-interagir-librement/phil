<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Node;

use Phil\JsonCanvas\BackgroundStyle;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Rectangle;

/**
 * A frame around other nodes. The format links no node to its group: a group holds the nodes that lie inside it,
 * as Canvas::nodesIn() finds them.
 */
final readonly class GroupNode extends Node
{
    public const string TYPE = 'group';

    /**
     * The fields of the format proper to the type, besides those of every node.
     *
     * @var list<string>
     */
    public const array FIELDS = ['label', 'background', 'backgroundStyle'];

    /**
     * @param string|null              $background the path of an image drawn behind the group
     * @param array<int|string, mixed> $extra
     *
     * @throws InvalidCanvas when the background path is empty
     */
    public function __construct(
        string $id,
        Rectangle $box,
        public ?string $label = null,
        public ?string $background = null,
        public ?BackgroundStyle $backgroundStyle = null,
        ?Color $color = null,
        array $extra = [],
    ) {
        if ('' === $background) {
            throw InvalidCanvas::at('background', 'the path is never empty');
        }

        parent::__construct($id, $box, $color, $extra);
    }

    public function withLabel(?string $label): self
    {
        return clone($this, ['label' => $label]);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    protected function ownFields(): array
    {
        return array_filter(
            ['label' => $this->label, 'background' => $this->background, 'backgroundStyle' => $this->backgroundStyle?->value],
            static fn (?string $value): bool => null !== $value,
        );
    }
}
