<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Keeps what is dispatched.
 */
final class RecordingBus implements MessageBusInterface
{
    /** @var list<Envelope> */
    public private(set) array $envelopes = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        return $this->envelopes[] = Envelope::wrap($message, $stamps);
    }
}
