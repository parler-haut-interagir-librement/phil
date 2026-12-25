<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

use LogicException;
use Override;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Transport\Sender\BatchSenderInterface;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;

/**
 * A transport that sends several messages at once, like Doctrine's or Redis's, and keeps each batch it is given; it
 * can be told to fail, as when the transport is down.
 */
final class BatchingSender implements BatchSenderInterface
{
    /** @var list<list<Envelope>> */
    public array $batches = [];

    /** @var list<SendCampaign> */
    public array $campaigns = [];

    public bool $down = false;

    #[Override]
    public function send(Envelope $envelope): Envelope
    {
        $message = $envelope->getMessage();

        if ($message instanceof SendCampaign) {
            $this->campaigns[] = $message;

            return $envelope;
        }

        throw new LogicException('A batch is sent at once, never message by message.');
    }

    #[Override]
    public function sendBatch(array $envelopes): array
    {
        if ($this->down) {
            throw new TransportException('The transport is down.');
        }

        $this->batches[] = array_values($envelopes);

        return $envelopes;
    }

    /**
     * A bus that routes every message to this transport.
     */
    public function bus(): MessageBus
    {
        $senders = new SendersLocator(['*' => ['queue']], new ServiceLocator(['queue' => fn (): self => $this]));

        return new MessageBus([new SendMessageMiddleware($senders)]);
    }

    /**
     * @return list<int>
     */
    public function sizes(): array
    {
        return array_map(count(...), $this->batches);
    }
}
