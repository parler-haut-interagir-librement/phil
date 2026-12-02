<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\DefaultCase;

enum DoubleDefault
{
    #[DefaultCase]
    case First;

    case Second;

    #[DefaultCase]
    case Third;
}
