<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

/**
 * What a person asks to do to the plans of a content.
 */
enum PlanOperation: string
{
    /** Name who answers for it. */
    case Assign = 'assign';

    /** Publish it at a date. */
    case Embargo = 'embargo';

    /** Give up that publication. */
    case LiftEmbargo = 'lift_embargo';

    /** Apply an action to it at a date. */
    case Expire = 'expire';

    /** Give up that action, or replace it by another one. */
    case Keep = 'keep';
}
