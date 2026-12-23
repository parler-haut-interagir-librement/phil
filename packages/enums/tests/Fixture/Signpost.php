<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture;

use Phil\Enums\Attribute\Description;
use Phil\Enums\Attribute\Label;

/**
 * Read by one test only, so that the per-process cache is always empty when that test reads it.
 */
enum Signpost
{
    #[Label('Exit')] #[Description('The way out')]
    case Out;
}
