<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Handler;

use Phil\NewsletterBundle\Application\Campaigns;
use Phil\NewsletterBundle\Application\Message\DispatchDueCampaigns;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Asks again for the campaigns whose messages nobody queues, starts the scheduled ones whose time has come, then closes
 * the messages whose worker stopped.
 */
#[AsMessageHandler]
final readonly class DispatchDueCampaignsHandler
{
    public function __construct(
        private Campaigns $campaigns,
    ) {
    }

    public function __invoke(DispatchDueCampaigns $message): void
    {
        $this->campaigns->askForStalled();
        $this->campaigns->startDue();
        $this->campaigns->closeInterrupted();
    }
}
