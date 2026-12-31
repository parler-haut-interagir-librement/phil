<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\ValueObject;

use Phil\Ddd\Identifier\Identifier;

/**
 * The identifier of a day with hours of its own.
 */
final readonly class StoredDateId extends Identifier
{
}
