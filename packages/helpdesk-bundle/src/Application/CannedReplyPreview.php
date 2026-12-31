<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Application;

/**
 * A canned reply as it is written for a request, for the agent to read before it is sent; its fingerprint tells
 * `Helpdesk::replyWith()` which text they read.
 */
final readonly class CannedReplyPreview
{
    public function __construct(
        public string $id,
        public string $text,
    ) {
    }

    public function fingerprint(): string
    {
        return hash('sha256', $this->text);
    }
}
