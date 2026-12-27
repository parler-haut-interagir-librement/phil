<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Override;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Keeps the messages it is given, or refuses them as a transport that is down.
 */
final class Bus implements MessageBusInterface
{
    /** @var list<object> */
    public array $messages = [];

    public bool $down = false;

    /** What the transport, or a handler of the same process, throws. */
    public ?TransportException $failure = null;

    #[Override]
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        if ($this->down) {
            throw new RuntimeException('The transport does not answer.');
        }

        if ($this->failure instanceof TransportException) {
            throw $this->failure;
        }

        $this->messages[] = $message;

        return new Envelope($message);
    }
}
