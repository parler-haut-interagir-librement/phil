<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture;

use DateTimeImmutable;
use Phil\DddBundle\Domain\Attribute\IntegrationEvent;
use Phil\DddBundle\Tests\Unit\Domain\Identifier\Fixture\ExampleId;

#[IntegrationEvent]
abstract readonly class ProductAbstracted
{
    public function __construct(
        public ExampleId $eventId,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
