<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

use DateTimeImmutable;

/**
 * A cart watched for its one reminder: the order's number, the address that consented, when the cart last changed,
 * the language the customer chose, and, once reminded, the hashes of the two links the reminder carried and until when each works. Only the hashes
 * are kept; the tokens are shown once, in the reminder.
 */
final class WatchedCart
{
    public private(set) ?DateTimeImmutable $remindedAt = null;

    public private(set) ?string $reopenHash = null;

    public private(set) ?DateTimeImmutable $reopenUntil = null;

    public private(set) ?string $unsubscribeHash = null;

    public private(set) ?DateTimeImmutable $unsubscribeUntil = null;

    public private(set) ?WatchEnd $end = null;

    public private(set) ?DateTimeImmutable $endedAt = null;

    public function __construct(
        public readonly string $orderNumber,
        public private(set) EmailAddress $address,
        public private(set) DateTimeImmutable $lastActivityAt,
        public private(set) ?CustomerLanguage $language = null,
    ) {
    }

    /**
     * A cart as a store kept it.
     */
    public static function restore(
        string $orderNumber,
        EmailAddress $address,
        DateTimeImmutable $lastActivityAt,
        ?DateTimeImmutable $remindedAt,
        ?string $reopenHash,
        ?DateTimeImmutable $reopenUntil,
        ?string $unsubscribeHash,
        ?DateTimeImmutable $unsubscribeUntil,
        ?WatchEnd $end,
        ?DateTimeImmutable $endedAt,
        ?CustomerLanguage $language = null,
    ): self {
        $cart = new self($orderNumber, $address, $lastActivityAt, $language);
        $cart->remindedAt = $remindedAt;
        $cart->reopenHash = $reopenHash;
        $cart->reopenUntil = $reopenUntil;
        $cart->unsubscribeHash = $unsubscribeHash;
        $cart->unsubscribeUntil = $unsubscribeUntil;
        $cart->end = $end;
        $cart->endedAt = $endedAt;

        return $cart;
    }

    /**
     * Neither reminded nor ended: the cart may still get its reminder.
     */
    public function isOpen(): bool
    {
        return !$this->remindedAt instanceof DateTimeImmutable && !$this->end instanceof WatchEnd;
    }

    /**
     * The cart changed: its delay starts again, and the address and the language the customer gives last are the ones
     * reminded; a change that names no language keeps the one chosen before.
     */
    public function touch(EmailAddress $address, DateTimeImmutable $at, ?CustomerLanguage $language = null): void
    {
        $this->address = $address;
        $this->language = $language ?? $this->language;

        $this->lastActivityAt = max($this->lastActivityAt, $at);
    }

    public function remind(DateTimeImmutable $at, string $reopenHash, DateTimeImmutable $reopenUntil, string $unsubscribeHash, DateTimeImmutable $unsubscribeUntil): void
    {
        $this->remindedAt = $at;
        $this->reopenHash = $reopenHash;
        $this->reopenUntil = $reopenUntil;
        $this->unsubscribeHash = $unsubscribeHash;
        $this->unsubscribeUntil = $unsubscribeUntil;
    }

    /**
     * The first end is kept: a cart reminded, then bought, says it was bought.
     */
    public function end(WatchEnd $end, DateTimeImmutable $at): void
    {
        if (!$this->end instanceof WatchEnd) {
            $this->end = $end;
            $this->endedAt = $at;
        }
    }

    public function reopens(DateTimeImmutable $at): bool
    {
        return !$this->end instanceof WatchEnd && $this->reopenUntil instanceof DateTimeImmutable && $at < $this->reopenUntil;
    }

    public function unsubscribes(DateTimeImmutable $at): bool
    {
        return $this->unsubscribeUntil instanceof DateTimeImmutable && $at < $this->unsubscribeUntil;
    }
}
