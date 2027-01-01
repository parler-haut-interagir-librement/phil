<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Claim;

/**
 * Why a person may not claim a listing now.
 */
enum ClaimObstacle: string
{
    case Writes = 'writes';
    case Waits = 'waits';
    case TooMany = 'too_many';
}
