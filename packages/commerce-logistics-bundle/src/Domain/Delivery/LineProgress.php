<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Delivery;

/**
 * Where one order line that ships stands: what was ordered, what left, what was cancelled and what is still to
 * deliver — « 10 commandés · 6 expédiés · 4 annulés · 0 à livrer ».
 */
final readonly class LineProgress
{
    /**
     * The units still to deliver: ordered, less shipped and cancelled.
     */
    public int $left;

    public function __construct(
        public string $line,
        public int $ordered,
        public int $shipped,
        public int $cancelled,
    ) {
        $this->left = $ordered - $shipped - $cancelled;
    }
}
