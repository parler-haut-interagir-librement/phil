<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\Money\Money;

/**
 * A variant as its family's page offers it: its SKU, its name, its value on each axis, its price — none when the
 * channel hides it — and whether it can be ordered now.
 */
final readonly class VariantView
{
    /**
     * @param array<string, string> $options axis → value
     * @param int                   $minimum the fewest units a line may hold, whose unit price `$price` is
     */
    public function __construct(
        public string $sku,
        public string $name,
        public array $options,
        public ?Money $price,
        public bool $orderable,
        public int $minimum = 1,
    ) {
    }
}
