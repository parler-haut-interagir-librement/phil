<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture;

use DateTime;
use Phil\DddBundle\Domain\Attribute\IntegrationEvent;
use Phil\DddBundle\Tests\Unit\Domain\Identifier\Fixture\ExampleId;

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
