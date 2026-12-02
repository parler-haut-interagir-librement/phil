<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\BitFlags;

#[BitFlags]
enum Flags: int
{
    case Read = 1;

    case Write = 2;

    case Both = 3;

    case None = 0;

    case Large = 8;

    case Negative = -4;
}
