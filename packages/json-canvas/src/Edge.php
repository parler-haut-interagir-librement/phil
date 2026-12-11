<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * A line from one node to another. An end left unset is drawn as the format says: no arrow at the start, an arrow
 * at the end; it stays unset when written back.
 */
final readonly class Edge
{
    private const array FIELDS = ['id', 'fromNode', 'fromSide', 'fromEnd', 'toNode', 'toSide', 'toEnd', 'color', 'label'];

    /**
     * @param array<int|string, mixed> $extra the fields beyond the format, written back after the others
     *
     * @throws InvalidCanvas when an id is empty or an extension uses the name of a field of the format
     */
    public function __construct(
        public string $id,
        public string $fromNode,
        public string $toNode,
        public ?Side $fromSide = null,
        public ?Side $toSide = null,
        public ?EdgeEnd $fromEnd = null,
        public ?EdgeEnd $toEnd = null,
        public ?Color $color = null,
        public ?string $label = null,
        public array $extra = [],
    ) {
        foreach (['id' => $id, 'fromNode' => $fromNode, 'toNode' => $toNode] as $field => $value) {
            if ('' === $value) {
                throw InvalidCanvas::at($field, 'an id is never empty');
            }
        }

        Extensions::check($extra, self::FIELDS);
    }

    /**
     * @internal
     *
     * @throws InvalidCanvas when the object is not an edge of JSON Canvas 1.0
     */
    public static function fromFields(Fields $fields): self
    {
        $id = $fields->string('id');
        $fromNode = $fields->string('fromNode');
        $toNode = $fields->string('toNode');
        $fromSide = $fields->optionalEnum('fromSide', Side::class);
        $toSide = $fields->optionalEnum('toSide', Side::class);
        $fromEnd = $fields->optionalEnum('fromEnd', EdgeEnd::class);
        $toEnd = $fields->optionalEnum('toEnd', EdgeEnd::class);
        $color = $fields->optionalColor('color');
        $label = $fields->optionalString('label');

        try {
            return new self($id, $fromNode, $toNode, $fromSide, $toSide, $fromEnd, $toEnd, $color, $label, $fields->extra(self::FIELDS));
        } catch (InvalidCanvas $invalidCanvas) {
            throw $invalidCanvas->within($fields->path);
        }
    }

    public function startShape(): EdgeEnd
    {
        return $this->fromEnd ?? EdgeEnd::None;
    }

    public function endShape(): EdgeEnd
    {
        return $this->toEnd ?? EdgeEnd::Arrow;
    }

    public function touches(string $nodeId): bool
    {
        return $nodeId === $this->fromNode || $nodeId === $this->toNode;
    }

    public function withLabel(?string $label): self
    {
        return clone($this, ['label' => $label]);
    }

    public function withColor(?Color $color): self
    {
        return clone($this, ['color' => $color]);
    }

    /**
     * @throws InvalidCanvas when the name carries no prefix, such as "mind-map:weight"
     */
    public function withExtra(string $name, mixed $value): self
    {
        $extra = $this->extra;
        $extra[Extensions::name($name)] = $value;

        return clone($this, ['extra' => $extra]);
    }

    public function withoutExtra(string $name): self
    {
        $extra = $this->extra;
        unset($extra[$name]);

        return clone($this, ['extra' => $extra]);
    }

    /**
     * The edge as JSON Canvas writes it: the fields of the format in its order, the unset ones left out, then the
     * extensions.
     *
     * @return array<int|string, mixed>
     */
    public function toArray(): array
    {
        $edge = array_filter([
            'id' => $this->id,
            'fromNode' => $this->fromNode,
            'fromSide' => $this->fromSide?->value,
            'fromEnd' => $this->fromEnd?->value,
            'toNode' => $this->toNode,
            'toSide' => $this->toSide?->value,
            'toEnd' => $this->toEnd?->value,
            'color' => $this->color?->value,
            'label' => $this->label,
        ], static fn (?string $value): bool => null !== $value);

        return $edge + $this->extra;
    }
}
