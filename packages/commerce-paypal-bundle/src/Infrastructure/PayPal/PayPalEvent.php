<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use JsonException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;

/**
 * A webhook event as PayPal posts it: its id, its type, such as `PAYMENT.CAPTURE.COMPLETED`, and the resource it is
 * about. Read before its signature is verified, so that a body that is no event is refused without asking PayPal.
 */
final readonly class PayPalEvent
{
    private function __construct(
        public string $id,
        public string $type,
        public PayPalObject $resource,
    ) {
    }

    /**
     * @throws InvalidNotification when the body is not an event of PayPal's shape
     */
    public static function fromPayload(string $payload): self
    {
        try {
            $decoded = json_decode($payload, true, 32, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidNotification::because('A PayPal webhook body is JSON.');
        }

        $event = new PayPalObject(\is_array($decoded) ? $decoded : []);
        $id = $event->id('id');
        $type = $event->string('event_type');

        if (null === $id || null === $type || 1 !== preg_match('/^[A-Z][A-Z0-9_.-]{0,127}$/D', $type)) {
            throw InvalidNotification::because('A PayPal webhook event has an id and a type.');
        }

        return new self($id, $type, $event->object('resource'));
    }
}
