<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Label;
use Phil\Enums\Attribute\RequiredMeta;
use Phil\Enums\Attribute\Weight;

// Without the accessors, the metadata is read from the attributes: the rule leaves it to the other one.
#[RequiredMeta(Label::class, Weight::class)]
enum Unread
{
    #[Label('One')] #[Weight(1)]
    case One;
}
