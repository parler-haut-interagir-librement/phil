<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Signing;

/**
 * What a line of a contract's journal records.
 */
enum JournalKind: string
{
    case Drafted = 'drafted';
    case Sent = 'sent';

    /** A signer was sent a signing link, first or again. */
    case Requested = 'requested';

    /** A signer opened the document, the first time. */
    case Opened = 'opened';
    case Signed = 'signed';
    case Declined = 'declined';

    /** The last signer signed: the contract is in force. */
    case Completed = 'completed';
    case Expired = 'expired';
    case Terminated = 'terminated';
    case Renewed = 'renewed';
}
