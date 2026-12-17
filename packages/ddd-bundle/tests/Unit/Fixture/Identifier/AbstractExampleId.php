<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Fixture\Identifier;

use Phil\Ddd\Identifier\Identifier;

/**
 * A subclass of `Identifier` that is still abstract: it names no class to build, so the integrations must leave it
 * alone.
 */
abstract readonly class AbstractExampleId extends Identifier
{
}
