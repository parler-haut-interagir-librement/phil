<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Enum;

/**
 * Where a claim on a listing stands.
 */
enum ClaimStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Refused = 'refused';
}
