<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use Override;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * A transport out of reach: it throws when it is counted, and after the first of its envelopes when it is listed.
 */
final readonly class BrokenReceiver implements ListableReceiverInterface, MessageCountAwareInterface
{
    public const string ERROR = 'Connection refused by db.internal.example.';

    /**
     * @param list<Envelope> $envelopes
     */
    public function __construct(
        private array $envelopes = [],
    ) {
    }

    #[Override]
    public function get(): iterable
    {
        return [];
    }

    #[Override]
    public function ack(Envelope $envelope): void
    {
    }

    #[Override]
    public function reject(Envelope $envelope): void
    {
    }

    #[Override]
    public function all(?int $limit = null): iterable
    {
        yield from $this->envelopes;

        throw new RuntimeException(self::ERROR);
    }

    #[Override]
    public function find(mixed $id): ?Envelope
    {
        throw new RuntimeException(self::ERROR);
    }

    #[Override]
    public function getMessageCount(): int
    {
        throw new RuntimeException(self::ERROR);
    }
}
