<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Alias;

enum Spelled: string
{
    #[Alias('Second')] #[Alias('shared')]
    case First = 'first';

    // Its own value and name, an alias that is no string, then one more alias after it that is a value.
    #[Alias('shared')] #[Alias('second')] #[Alias('Second')] #[Alias(7)] #[Alias('first')]
    case Second = 'second';

    // The alias two cases share belongs to the first one that declares it.
    #[Alias('shared')]
    case Third = 'third';
}
