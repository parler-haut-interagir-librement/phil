<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture\PHPStan;

use Phil\Enums\Attribute\TransitionsTo;
use Phil\Enums\Tests\Fixture\Lifecycle as Flow;

/**
 * The ways a `#[TransitionsTo]` reaches a case of another enum, imported under an alias: directly, through a
 * constant, and among cases of its own. The rule test reads it; the analysis of the repository expects its three
 * errors through an ignore of `phil-dev.php`.
 */
enum StrayTransitions
{
    public const Flow ESCAPE = Flow::Archived;

    #[TransitionsTo(self::Kept, Flow::Draft)]
    case Started;

    #[TransitionsTo(self::ESCAPE)]
    case Kept;

    #[TransitionsTo(self::Clean, Flow::Published, self::Final)]
    case Mixed;

    #[TransitionsTo(self::Started, self::Kept)]
    case Clean;

    case Final;
}
