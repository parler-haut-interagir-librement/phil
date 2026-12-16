<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture;

use Phil\DddBundle\Domain\Attribute\IntegrationEvent;

/**
 * An event inherits the properties of its parent, which travel with it.
 */
#[IntegrationEvent]
final readonly class ProductRenamed extends ProductAbstracted
{
}
