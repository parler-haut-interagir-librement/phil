<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use JsonException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;

/**
 * An event of Stripe as its webhook sends it: its id, its type, its mode and the object it is about.
 */
final readonly class StripeEvent
{
    private function __construct(
        public string $id,
        public string $type,
        public bool $livemode,
        public StripeObject $object,
    ) {
    }

    /**
     * @throws InvalidNotification when the body is not one of Stripe's events
     */
    public static function fromPayload(string $payload): self
    {
        try {
            $decoded = json_decode($payload, true, 32, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidNotification::because('A Stripe notification is JSON of 32 levels at most.');
        }

        $event = new StripeObject(\is_array($decoded) ? $decoded : []);
        $id = $event->id('id', 'evt_');
        $type = $event->string('type');
        $livemode = $event->bool('livemode');
        $object = $event->object('data')->object('object');

        if ('event' !== $event->string('object') || null === $id || null === $type || 1 !== preg_match('/^[a-z_]{1,40}(?:\.[a-z_]{1,40}){1,3}$/D', $type) || null === $livemode || null === $object->string('object')) {
            throw InvalidNotification::because('A Stripe notification is an event: an id, a type, a mode and an object.');
        }

        return new self($id, $type, $livemode, $object);
    }
}
