<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Memory;

/**
 * How far the translation of a unit was checked.
 */
enum Reliability: string
{
    /** Checked by a reviewer. */
    case Reviewed = 'reviewed';

    /** Written or accepted by a translator, checked by nobody else. */
    case Unreviewed = 'unreviewed';

    /** Read from a file made elsewhere. */
    case Imported = 'imported';
}
