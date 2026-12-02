<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\BitFlags;

#[BitFlags]
enum PureFlags
{
    case Read;
}
