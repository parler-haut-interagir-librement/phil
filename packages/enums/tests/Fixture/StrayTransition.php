<?php

declare(strict_types=1);

namespace Phil\Enums\Tests\Fixture;

use Phil\Enums\Attribute\TransitionsTo;
use Phil\Enums\Traits\AsStatefulEnumTrait;

/**
 * A case that names a case of another enum as its next state: the run time refuses it on the first reading, the
 * declaration rule at analysis time. The rule test reads it; the analysis of the repository expects its error
 * through an ignore of `phil-dev.php` that fails if the rule stops reporting it.
 */
enum StrayTransition
{
    use AsStatefulEnumTrait;

    #[TransitionsTo(Lifecycle::Draft)]
    case Lost;
}
