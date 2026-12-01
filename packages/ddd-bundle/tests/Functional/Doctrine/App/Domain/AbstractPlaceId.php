<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Doctrine\App\Domain;

use Phil\DddBundle\Domain\Identifier\Identifier;

/**
 * An abstract identifier in the scanned folder: it names no column class, and the bundle leaves it alone.
 */
abstract readonly class AbstractPlaceId extends Identifier
{
}
