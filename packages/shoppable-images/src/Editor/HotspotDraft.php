<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Editor;

use Phil\ShoppableImages\Hotspot;

/**
 * A hotspot as the editor shows it: its fields as they were typed, and what is wrong with them.
 */
final readonly class HotspotDraft
{
    /**
     * @param string               $left     percents from the left edge, such as `12.5`
     * @param string               $top      percents from the top edge
     * @param list<HotspotProblem> $problems
     */
    public function __construct(
        public string $sku = '',
        public string $left = '',
        public string $top = '',
        public array $problems = [],
    ) {
    }

    public static function of(Hotspot $hotspot): self
    {
        return new self($hotspot->sku, rtrim($hotspot->position->left(), '%'), rtrim($hotspot->position->top(), '%'));
    }

    public function has(HotspotProblem $problem): bool
    {
        return \in_array($problem, $this->problems, true);
    }
}
