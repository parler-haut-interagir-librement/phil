<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Announcement;

use InvalidArgumentException;

/**
 * A message the site posts to the chat service, one way: nothing posted there comes back to the site.
 */
final readonly class Announcement
{
    public AllowedMentions $mentions;

    /**
     * @param bool $silent posted without a push notification, still visible in the channel
     */
    public function __construct(
        public string $content,
        ?AllowedMentions $mentions = null,
        public bool $silent = false,
    ) {
        if ('' === trim($content)) {
            throw new InvalidArgumentException('An announcement needs some text.');
        }

        $this->mentions = $mentions ?? AllowedMentions::none();
    }
}
