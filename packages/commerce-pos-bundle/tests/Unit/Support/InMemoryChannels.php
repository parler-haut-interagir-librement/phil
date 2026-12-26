<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceBundle\Domain\Repository\ChannelRepository;

final class InMemoryChannels implements ChannelRepository
{
    /** @var array<string, Channel> */
    private array $channels = [];

    #[Override]
    public function find(string $code): ?Channel
    {
        return $this->channels[$code] ?? null;
    }

    #[Override]
    public function all(): array
    {
        return array_values($this->channels);
    }

    #[Override]
    public function add(Channel $channel): void
    {
        $this->channels[$channel->code] = $channel;
    }
}
