<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture;

use DateTimeImmutable;
use Phil\DddBundle\Domain\Attribute\IntegrationEvent;
use Phil\DddBundle\Tests\Unit\Domain\Identifier\Fixture\ExampleId;

#[IntegrationEvent]
final readonly class ProductPublished
{
    /**
     * @param list<ExampleId>                      $categories
     * @param array<string, list<int|string>|null> $labels
     */
    public function __construct(
        public ExampleId $eventId,
        public DateTimeImmutable $occurredAt,
        public ExampleId $productId,
        public ?ExampleId $replacedId,
        public ExampleId|string $reference,
        public string $sku,
        public int $stock,
        public float $weight,
        public bool $listed,
        public ?DateTimeImmutable $withdrawnAt,
        public array $categories,
        public array $labels,
    ) {
    }
}
