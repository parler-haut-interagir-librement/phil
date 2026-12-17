<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan\Fixture;

use Phil\Ddd\Attribute\IntegrationEvent;
use Phil\Ddd\Attribute\SharedContract;

/**
 * Two mistakes in one class: an interface is the only shared type, and an integration event is readonly.
 */
#[IntegrationEvent]
#[SharedContract]
final class Mutable
{
}
