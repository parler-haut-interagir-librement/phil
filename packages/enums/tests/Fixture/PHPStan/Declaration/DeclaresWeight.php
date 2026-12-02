<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Meta;
use Phil\Enums\Attribute\Weight;

/**
 * Declares #[Weight] for the enums that use it.
 */
#[Meta(Weight::class)]
trait DeclaresWeight
{
}
