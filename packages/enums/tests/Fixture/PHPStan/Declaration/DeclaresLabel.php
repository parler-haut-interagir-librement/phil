<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Label;
use Phil\Enums\Attribute\Meta;

/**
 * Declares #[Label] for the enums that use it.
 */
#[Meta(Label::class)]
trait DeclaresLabel
{
}
