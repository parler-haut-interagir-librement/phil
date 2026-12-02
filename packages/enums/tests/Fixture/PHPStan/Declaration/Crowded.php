<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan\Declaration;

use Phil\Enums\Attribute\DefaultCase;
use Phil\Enums\Attribute\Description;
use Phil\Enums\Attribute\Label;
use Phil\Enums\Attribute\Meta;
use Phil\Enums\Attribute\RequiredMeta;
use Phil\Enums\Attribute\Weight;
use Phil\Enums\Tests\Fixture\Attribute\Color;
use Phil\Enums\Tests\Fixture\Attribute\Mass;
use Phil\Enums\Traits\AsMetadatableEnumTrait;

// Declarations spread over the enum and two traits, and a mistake of each kind in the same enum.
#[Meta(Description::class)]
#[RequiredMeta(Label::class, Weight::class, Description::class, Color::class, Mass::class)]
enum Crowded
{
    use AsMetadatableEnumTrait;
    use DeclaresLabel;
    use DeclaresWeight;

    #[DefaultCase] #[Label('One')] #[Weight(-1)] #[Description('One')] #[Color('red')] #[Mass(1)]
    case One;

    #[DefaultCase] #[Label('Two')] #[Weight(1)] #[Description('Two')] #[Color('blue')] #[Mass(2)]
    case Two;
}
