<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application;

use Phil\ChatCommunity\Application\Port\AnnouncementOptions;
use Phil\ChatCommunity\Domain\Announcement\Announcement;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;

/**
 * Posts announcements through symfony/notifier, so that any of its chat transports carries them.
 */
final readonly class AnnouncementPublisher
{
    /**
     * @param string|null $transport the notifier transport to use, such as `discord`; null for the chatter's default
     */
    public function __construct(
        private ChatterInterface $chatter,
        private AnnouncementOptions $options,
        private ?string $transport = null,
    ) {
    }

    public function publish(Announcement $announcement): void
    {
        $message = new ChatMessage($announcement->content, $this->options->for($announcement));
        $message->transport($this->transport);

        $this->chatter->send($message);
    }
}
