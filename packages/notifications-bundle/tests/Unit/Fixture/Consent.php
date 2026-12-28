<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Override;
use Phil\NotificationsBundle\Application\Contract\ChannelConsent;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Throwable;

/**
 * Allows or refuses every channel, or throws as a store that is down, and keeps what it is asked.
 */
final class Consent implements ChannelConsent
{
    /** @var list<array{string, RecipientInterface}> */
    public array $asked = [];

    public function __construct(
        public bool|Throwable $answer,
    ) {
    }

    #[Override]
    public function allows(string $channel, RecipientInterface $contact): bool
    {
        $this->asked[] = [$channel, $contact];

        if ($this->answer instanceof Throwable) {
            throw $this->answer;
        }

        return $this->answer;
    }
}
