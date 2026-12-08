<?php

declare(strict_types=1);

namespace Phil\TextDiff;

/**
 * Where a stretch of a three-way merge comes from: the base both sides kept, one side's change, the same change made on
 * both sides, or two different changes to the same stretch of the base.
 */
enum MergeChunkKind: string
{
    case Unchanged = 'unchanged';
    case Ours = 'ours';
    case Theirs = 'theirs';
    case Both = 'both';
    case Conflict = 'conflict';
}
