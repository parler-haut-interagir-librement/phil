<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan\Fixture;

use Phil\Ddd\Attribute\IntegrationEvent;

/**
 * An event inherits the properties of its parent, which travel with it.
 */
#[IntegrationEvent]
final readonly class ProductRenamed extends ProductAbstracted
{
}
