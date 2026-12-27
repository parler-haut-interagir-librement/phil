<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Override;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Keeps the messages it is given, or refuses them as a transport that is down.
 */
final class Bus implements MessageBusInterface
{
    /** @var list<object> */
    public array $messages = [];

    public bool $down = false;

    #[Override]
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        if ($this->down) {
            throw new RuntimeException('The transport does not answer.');
        }

        $this->messages[] = $message;

        return new Envelope($message);
    }
}
