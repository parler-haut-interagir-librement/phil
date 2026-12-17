<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan\Fixture;

use DateTime;
use Phil\Ddd\Attribute\IntegrationEvent;
use Phil\Ddd\Tests\Unit\Identifier\Fixture\ExampleId;

#[IntegrationEvent]
final class ProductLeaked
{
    /**
     * @param list<Product> $products
     * @param array<mixed>  $extra
     */
    public function __construct(
        public string $eventId,
        public DateTime $occurredAt,
        public Product $product,
        public ExampleId|Product $either,
        public array $products,
        public array $extra,
    ) {
    }
}
