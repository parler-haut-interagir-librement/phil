<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

/**
 * What happened to a field between two versions of a content.
 */
enum ChangeKind: string
{
    case Added = 'added';

    case Removed = 'removed';

    case Changed = 'changed';
}
