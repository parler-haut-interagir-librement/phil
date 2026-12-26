<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use Override;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class RecordingBus implements MessageBusInterface
{
    /** @var list<object> */
    public array $messages = [];

    public bool $isDown = false;

    #[Override]
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        if ($this->isDown) {
            throw new RuntimeException('The queue is down.');
        }

        $this->messages[] = $message;

        return new Envelope($message, $stamps);
    }
}
