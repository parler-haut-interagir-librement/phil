<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Fixture;

use Phil\LiveStreamBundle\Application\Contract\LiveStatus;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;

/**
 * A platform that answers what the test sets.
 */
final class ScriptedLiveStatus implements LiveStatus
{
    public function __construct(public ?bool $online)
    {
    }

    public function isLive(Channel $channel): ?bool
    {
        return $this->online;
    }
}
