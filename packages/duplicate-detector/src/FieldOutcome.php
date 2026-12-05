<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

/**
 * What became of a rule in a comparison.
 */
enum FieldOutcome: string
{
    /** Both records have the field: it weighs by its level. */
    case Compared = 'compared';

    /** One record or both lack the field: it weighs nothing, neither for nor against. */
    case Missing = 'missing';

    /** The field is sensitive and the caller did not allow it: it was not read. */
    case Sensitive = 'sensitive';
}
