<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * How one competency relates to another beside the tree, with the names CASE gives these associations: the origin
 * `isRelatedTo`, `precedes`, `isPeerOf`, `isPartOf`, is an `exactMatchOf` or is `replacedBy` the destination.
 */
enum AssociationType: string
{
    case IsRelatedTo = 'isRelatedTo';
    case Precedes = 'precedes';
    case IsPeerOf = 'isPeerOf';
    case IsPartOf = 'isPartOf';
    case ExactMatchOf = 'exactMatchOf';
    case ReplacedBy = 'replacedBy';
}
