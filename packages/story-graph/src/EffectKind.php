<?php

declare(strict_types=1);

namespace Phil\StoryGraph;

/**
 * What an effect does to its variable.
 */
enum EffectKind: string
{
    /** The variable takes the value, of the kind the story declares for it. */
    case Set = 'set';

    /** The integer variable grows by the value, or shrinks by a negative one, saturating at the integer bound. */
    case Add = 'add';
}
