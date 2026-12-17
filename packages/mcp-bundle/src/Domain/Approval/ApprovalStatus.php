<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain\Approval;

enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Denied = 'denied';

    /** The approved call ran: an approval allows one call only. */
    case Used = 'used';
}
