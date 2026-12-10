<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Exception;

use DomainException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\DddBundle\Domain\Exception\DomainError;

/**
 * A notification whose signature verifies, for a payment it names, with a status the adapter does not know: neither
 * a new payment nor a settled one, so the payment is set aside for someone to check with the processor rather than
 * guessed at. An adapter throws it from `PaymentTerminal::read()`; `TerminalPayments::notify()` catches it.
 */
final class UnknownTerminalStatus extends DomainException implements DomainError
{
    private const string VISIBLE_ASCII = '/^[\x21-\x7E]{1,255}$/D';

    /**
     * @param string $notification the processor's own id of the notification
     * @param string $payment      the payment id the charge carried
     * @param string $status       the processor's status, as it sent it, 1 to 64 visible ASCII characters
     *
     * @throws InvalidNotification when one of them is not visible ASCII of that length, as a notification nobody can read
     */
    public function __construct(
        public readonly string $notification,
        public readonly string $payment,
        public readonly string $status,
    ) {
        if (1 !== preg_match(self::VISIBLE_ASCII, $notification) || 1 !== preg_match(self::VISIBLE_ASCII, $payment) || 1 !== preg_match('/^[\x21-\x7E]{1,64}$/D', $status)) {
            throw InvalidNotification::because('An unknown terminal status names its notification and its payment in 1 to 255 visible ASCII characters, and itself in 1 to 64.');
        }

        parent::__construct(\sprintf('The terminal notification %s gives the payment %s the unknown status "%s".', $notification, $payment, $status));
    }

    /**
     * @throws InvalidNotification when one of them is not visible ASCII of its length
     */
    public static function of(string $notification, string $payment, string $status): self
    {
        return new self($notification, $payment, $status);
    }
}
