<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Message;

/**
 * Sends a speaker their personal link. It carries no token: the handler issues a fresh link.
 */
final readonly class SendSpeakerLink
{
    public function __construct(
        public string $participation,
    ) {
    }
}
