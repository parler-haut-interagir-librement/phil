<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture;

use Phil\DddBundle\Domain\Attribute\IntegrationEvent;
use Phil\DddBundle\Domain\Attribute\SharedContract;

/**
 * Two mistakes in one class: an interface is the only shared type, and an integration event is readonly.
 */
#[IntegrationEvent]
#[SharedContract]
final class Mutable
{
}
