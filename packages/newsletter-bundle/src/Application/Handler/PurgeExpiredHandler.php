<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Handler;

use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Application\Message\PurgeExpired;
use Phil\NewsletterBundle\Application\Retention;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Deletes a bounded share of what expired, and asks the inactive subscribers whether they stay; the next hour goes on.
 */
#[AsMessageHandler]
final readonly class PurgeExpiredHandler
{
    /** What one message deletes at most, of each kind. */
    public const int LIMIT = 10_000;

    public function __construct(
        private Retention $retention,
        private ?Inactivity $inactivity = null,
    ) {
    }

    public function __invoke(PurgeExpired $message): void
    {
        $this->retention->purge(self::LIMIT);
        $this->inactivity?->review(self::LIMIT);
    }
}
