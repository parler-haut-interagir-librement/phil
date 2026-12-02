<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\Label;
use Phil\Enums\Attribute\Meta;
use Phil\Enums\Attribute\RequiredMeta;
use Phil\Enums\Attribute\Weight;
use Phil\Enums\Traits\AsMetadatableEnumTrait;

#[Meta(Label::class, Weight::class)]
#[RequiredMeta(Label::class, Weight::class)]
enum Declared
{
    use AsMetadatableEnumTrait;

    #[Label('One')] #[Weight(1)]
    case One;
}
