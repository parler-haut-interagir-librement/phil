<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Alias;

enum Numbered: int
{
    #[Alias('2')]
    case One = 1;

    case Two = 2;
}
