<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Application\Contract;

use Phil\LiveStreamBundle\Domain\ValueObject\Channel;

/**
 * Asks a platform whether a channel is on the air.
 */
interface LiveStatus
{
    /**
     * True or false as the platform answers; null when it cannot say, for a platform this adapter does not serve or
     * when it does not answer, so that a failed check changes nothing.
     */
    public function isLive(Channel $channel): ?bool;
}
