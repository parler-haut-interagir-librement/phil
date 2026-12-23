<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Message;

use DateTimeImmutable;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;

/**
 * Sends one recipient their digest, by identifier.
 */
final readonly class SendDigest
{
    /**
     * @param ?DateTimeImmutable $since how far back the digest looks, the same however often the message is tried again;
     *                                  the window of the frequency before the moment it is handled when null
     */
    public function __construct(
        public string $recipient,
        public DigestFrequency $frequency,
        public ?DateTimeImmutable $since = null,
    ) {
    }

    /**
     * Reads a message queued before 0.7.3 too, which has no `since`.
     *
     * @param array{recipient: string, frequency: DigestFrequency, since?: ?DateTimeImmutable} $data
     */
    public function __unserialize(array $data): void
    {
        $this->recipient = $data['recipient'];
        $this->frequency = $data['frequency'];
        $this->since = $data['since'] ?? null;
    }
}
