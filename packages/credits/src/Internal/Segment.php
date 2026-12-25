<?php

declare(strict_types=1);

namespace Phil\Credits\Internal;

/**
 * A sentence of a line, the address of the licence it names, its language when it is not the page's, and the name it ends
 * with, which a page isolates from the direction of the text around it.
 *
 * @internal
 */
final readonly class Segment
{
    public function __construct(
        public string $text,
        public ?string $url = null,
        public ?string $language = null,
        public ?string $name = null,
    ) {
    }
}
