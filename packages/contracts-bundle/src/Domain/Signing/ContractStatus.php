<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Signing;

/**
 * Where a contract stands at an instant, computed from its dates.
 */
enum ContractStatus: string
{
    /** Not sent yet: its document may still be drafted again. */
    case Draft = 'draft';

    /** Sent, awaiting a signature, before its deadline. */
    case Sent = 'sent';

    /** A signer declined to sign. */
    case Declined = 'declined';

    /** Its deadline passed before every signer signed. */
    case Expired = 'expired';

    /** Signed by every signer, and within its term. */
    case InForce = 'in_force';

    /** Signed, and past the end of its term. */
    case Ended = 'ended';

    /** Withdrawn before every signature, or terminated while in force. */
    case Terminated = 'terminated';
}
