<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * A payment method the buyer saved with the processor, and agreed to be charged on later without them: the
 * processor's references of the customer and of the method, never a card number.
 *
 * The application keeps it with the buyer's consent — what is charged, when, and how to withdraw — and hands it to
 * `Payments::chargeOffSession()`; the gateway of its method reads the references.
 */
final readonly class SavedPaymentMethod
{
    private function __construct(
        public string $method,
        public string $customerReference,
        public string $methodReference,
    ) {
    }

    public static function of(string $method, string $customerReference, string $methodReference): self
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method)) {
            throw InvalidValue::because(\sprintf('"%s" is not a payment method: up to 32 lowercase letters, digits or "_", starting with a letter.', $method));
        }

        foreach ([$customerReference, $methodReference] as $reference) {
            if (1 !== preg_match('/^[\x21-\x7E]{1,255}$/D', $reference)) {
                throw InvalidValue::because('A reference of a saved payment method is 1 to 255 visible ASCII characters.');
            }
        }

        return new self($method, $customerReference, $methodReference);
    }
}
