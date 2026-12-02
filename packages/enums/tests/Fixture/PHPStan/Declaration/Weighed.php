<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Weight;

enum Weighed
{
    #[Weight(-1)]
    case Light;

    #[Weight(0)]
    case Nothing;

    #[Weight(-5)]
    case Lighter;

    #[Weight('heavy')]
    case Named;

    #[Weight(3)]
    case Heavy;
}
