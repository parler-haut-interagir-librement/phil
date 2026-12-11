<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

use Phil\ChatCommunity\Domain\Announcement\Announcement;
use Symfony\Component\Notifier\Message\MessageOptionsInterface;

/**
 * Translates an announcement's mentions and silence into the options of one notifier transport.
 */
interface AnnouncementOptions
{
    public function for(Announcement $announcement): MessageOptionsInterface;
}
