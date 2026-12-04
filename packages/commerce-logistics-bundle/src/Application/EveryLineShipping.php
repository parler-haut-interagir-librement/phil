<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use Override;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;

/**
 * Ships a line unless one of the `LineShipping` says it does not, the first no ending the search; with none, every
 * line ships.
 */
final readonly class EveryLineShipping implements LineShipping
{
    /**
     * @param iterable<LineShipping> $shippings
     */
    public function __construct(
        private iterable $shippings = [],
    ) {
    }

    #[Override]
    public function ships(OrderLine $line): bool
    {
        foreach ($this->shippings as $shipping) {
            if (!$shipping->ships($line)) {
                return false;
            }
        }

        return true;
    }
}
