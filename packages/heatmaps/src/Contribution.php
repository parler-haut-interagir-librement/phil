<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

/**
 * What one page view sends, once, when it ends: the path, where it was clicked, and how far down it was read. It
 * carries no identifier, no element, no text and no instant of its own.
 */
final readonly class Contribution
{
    /**
     * @param list<Point> $clicks
     */
    public function __construct(
        public string $path,
        public array $clicks = [],
        public ?ScrollBand $scroll = null,
    ) {
    }
}
