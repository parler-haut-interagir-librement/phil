<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan\Fixture;

use DateTimeImmutable;
use Phil\Ddd\Attribute\IntegrationEvent;
use Phil\Ddd\Tests\Unit\Identifier\Fixture\ExampleId;

#[IntegrationEvent]
abstract readonly class ProductAbstracted
{
    public function __construct(
        public ExampleId $eventId,
        public DateTimeImmutable $occurredAt,
    ) {
    }
}
