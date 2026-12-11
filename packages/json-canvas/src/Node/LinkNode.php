<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Node;

use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Rectangle;

/**
 * A node that shows a web page by its address.
 */
final readonly class LinkNode extends Node
{
    public const string TYPE = 'link';

    /**
     * The fields of the format proper to the type, besides those of every node.
     *
     * @var list<string>
     */
    public const array FIELDS = ['url'];

    /**
     * @param array<int|string, mixed> $extra
     *
     * @throws InvalidCanvas when the address is empty
     */
    public function __construct(
        string $id,
        Rectangle $box,
        public string $url,
        ?Color $color = null,
        array $extra = [],
    ) {
        if ('' === $url) {
            throw InvalidCanvas::at('url', 'the address is never empty');
        }

        parent::__construct($id, $box, $color, $extra);
    }

    /**
     * Whether the address is an http or https one. The format accepts any string: show or follow no other, such as
     * a `javascript:` address from a canvas received.
     */
    public function isWebAddress(): bool
    {
        return 1 === preg_match('~^https?://[^\s/?#]+~i', $this->url);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    protected function ownFields(): array
    {
        return ['url' => $this->url];
    }
}
