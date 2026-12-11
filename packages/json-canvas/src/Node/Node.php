<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Node;

use Phil\JsonCanvas\BackgroundStyle;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Extensions;
use Phil\JsonCanvas\Fields;
use Phil\JsonCanvas\Rectangle;

/**
 * A node of a canvas. Its place in the canvas's list is its stacking order: the first is drawn at the back.
 */
abstract readonly class Node
{
    private const array COMMON = ['id', 'type', 'x', 'y', 'width', 'height', 'color'];

    /**
     * The fields of the format proper to the type, besides those of every node.
     *
     * @var list<string>
     */
    public const array FIELDS = [];

    /**
     * @param array<int|string, mixed> $extra the fields beyond the format, written back after the others
     *
     * @throws InvalidCanvas when the id is empty or an extension uses the name of a field of the format
     */
    public function __construct(
        public string $id,
        public Rectangle $box,
        public ?Color $color = null,
        public array $extra = [],
    ) {
        if ('' === $id) {
            throw InvalidCanvas::at('id', 'an id is never empty');
        }

        Extensions::check($extra, self::fieldsWith(static::FIELDS));
    }

    /**
     * @throws InvalidCanvas when the object is not a node of JSON Canvas 1.0
     */
    public static function fromFields(Fields $fields): self
    {
        $type = $fields->string('type');
        $id = $fields->string('id');

        try {
            $box = new Rectangle($fields->integer('x'), $fields->integer('y'), $fields->integer('width'), $fields->integer('height'));
            $color = $fields->optionalColor('color');

            return match ($type) {
                TextNode::TYPE => new TextNode($id, $box, $fields->string('text'), $color, $fields->extra(self::fieldsWith(TextNode::FIELDS))),
                FileNode::TYPE => new FileNode($id, $box, $fields->string('file'), $fields->optionalString('subpath'), $color, $fields->extra(self::fieldsWith(FileNode::FIELDS))),
                LinkNode::TYPE => new LinkNode($id, $box, $fields->string('url'), $color, $fields->extra(self::fieldsWith(LinkNode::FIELDS))),
                GroupNode::TYPE => new GroupNode(
                    $id,
                    $box,
                    $fields->optionalString('label'),
                    $fields->optionalString('background'),
                    $fields->optionalEnum('backgroundStyle', BackgroundStyle::class),
                    $color,
                    $fields->extra(self::fieldsWith(GroupNode::FIELDS)),
                ),
                default => new UnknownNode($type, $id, $box, $color, $fields->extra(self::COMMON)),
            };
        } catch (InvalidCanvas $invalidCanvas) {
            throw $invalidCanvas->within($fields->path);
        }
    }

    abstract public function type(): string;

    /**
     * The node as JSON Canvas writes it: the fields of the format in its order, then the extensions.
     *
     * @return array<int|string, mixed>
     */
    public function toArray(): array
    {
        $node = ['id' => $this->id, 'type' => $this->type(), ...$this->ownFields()];
        $node['x'] = $this->box->x;
        $node['y'] = $this->box->y;
        $node['width'] = $this->box->width;
        $node['height'] = $this->box->height;

        if ($this->color instanceof Color) {
            $node['color'] = $this->color->value;
        }

        return $node + $this->extra;
    }

    public function withBox(Rectangle $box): static
    {
        return clone($this, ['box' => $box]);
    }

    public function movedBy(int $dx, int $dy): static
    {
        return $this->withBox($this->box->movedBy($dx, $dy));
    }

    public function withColor(?Color $color): static
    {
        return clone($this, ['color' => $color]);
    }

    /**
     * @throws InvalidCanvas when the name carries no prefix, such as "mind-map:folded"
     */
    public function withExtra(string $name, mixed $value): static
    {
        $extra = $this->extra;
        $extra[Extensions::name($name)] = $value;

        return clone($this, ['extra' => $extra]);
    }

    public function withoutExtra(string $name): static
    {
        $extra = $this->extra;
        unset($extra[$name]);

        return clone($this, ['extra' => $extra]);
    }

    /**
     * The fields of the format proper to this type, in the order they are written, null ones left out.
     *
     * @return array<string, string>
     */
    abstract protected function ownFields(): array;

    /**
     * @param list<string> $own
     *
     * @return list<string>
     */
    private static function fieldsWith(array $own): array
    {
        return [...self::COMMON, ...$own];
    }
}
