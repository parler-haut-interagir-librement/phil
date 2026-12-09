<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Contract;

use Phil\WebmentionBundle\Domain\Mention;

/**
 * Whether a verified mention is shown at once, or held for a moderator. Asked only while no moderator has decided:
 * a mention approved or refused keeps its decision.
 */
interface ApprovalPolicy
{
    public function approves(Mention $mention): bool;
}
