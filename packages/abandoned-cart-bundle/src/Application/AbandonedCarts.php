<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use Phil\AbandonedCartBundle\Domain\Reminder;
use Phil\AbandonedCartBundle\Domain\ReminderPolicy;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Domain\SweepResult;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\CommerceBundle\Application\SecretToken;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use SensitiveParameter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * One reminder per cart, and only to an address that expressly consented. The application calls `watch()` after each
 * change of a cart whose customer gave an address, and runs `sweep()`, `purge()` and `purgeConsents()` on a
 * schedule, committing after each; `OrderEndListener` ends the watch when the order is paid or cancelled.
 *
 * Before a reminder leaves, the order and the consent are read again: a cart bought, emptied or withdrawn from in the
 * meantime is not reminded of. The cart is marked reminded before it is handed to the sender, so that a failure, or a
 * crash, never leads to a second reminder.
 */
final readonly class AbandonedCarts
{
    public const string SWEEP_LOCK = 'phil_abandoned_cart.sweep';

    /** Renewed before each cart: one sender stuck past it lets the next sweep start. */
    private const float SWEEP_LOCK_TTL = 300.0;

    /**
     * @param LockFactory $locks its store shared by every host that sweeps, so that two sweeps never remind of a cart twice
     */
    public function __construct(
        private WatchedCarts $carts,
        private OrderRepository $orders,
        private ReminderConsents $consents,
        private ReminderSender $sender,
        private SenderIdentity $identity,
        private LockFactory $locks,
        private ReminderPolicy $policy = new ReminderPolicy(),
    ) {
    }

    /**
     * Watches the cart for its reminder, or starts its delay again; the address and the language given last are the
     * ones reminded.
     *
     * @param string|null $language the language the customer chose, such as "fr_CA"; `null` keeps the one given before,
     *                              or leaves the reminder in the sender's
     *
     * @return bool whether the cart is watched: not when the order is not a cart, when the address has not consented
     *              (nothing of it is then kept), or when the cart was already reminded or its watch ended
     *
     * @throws InvalidAbandonedCart when the address or the language is not one
     */
    public function watch(Order $cart, string $address, DateTimeImmutable $at, ?string $language = null): bool
    {
        $address = EmailAddress::fromString($address);
        $language = null === $language ? null : CustomerLanguage::fromString($language);

        if (OrderState::Cart !== $cart->state() || !$this->consents->allows($address)) {
            return false;
        }

        $watched = $this->carts->find($cart->number);

        if (!$watched instanceof WatchedCart) {
            $this->carts->save(new WatchedCart($cart->number, $address, $at, $language));

            return true;
        }

        if (!$watched->isOpen()) {
            return false;
        }

        $watched->touch($address, $at, $language);
        $this->carts->save($watched);

        return true;
    }

    /**
     * Ends the watch of a cart, when there is one.
     */
    public function end(string $orderNumber, WatchEnd $end, DateTimeImmutable $at): void
    {
        $watched = $this->carts->find($orderNumber);

        if ($watched instanceof WatchedCart) {
            $watched->end($end, $at);
            $this->carts->save($watched);
        }
    }

    /**
     * Reminds of the carts left untouched past the delay, `$limit` at most, under a lock: while another sweep holds it,
     * this one does nothing and says so.
     */
    public function sweep(DateTimeImmutable $at, int $limit = 500): SweepResult
    {
        $lock = $this->locks->createLock(self::SWEEP_LOCK, self::SWEEP_LOCK_TTL);

        if (!$lock->acquire()) {
            return SweepResult::busy();
        }

        try {
            return $this->sweepLocked($at, max(1, min($limit, 10_000)), $lock);
        } finally {
            $lock->release();
        }
    }

    /**
     * The order number of the cart the link of a reminder reopens, to put back in the visitor's session without signing
     * them in; `null` for a token unknown or expired, or a cart no longer one. The link works more than once until it
     * expires: mail filters often open a link before the customer does.
     */
    public function reopen(#[SensitiveParameter] string $token, DateTimeImmutable $at): ?string
    {
        $hash = SecretToken::hash($token);
        $watched = null === $hash ? null : $this->carts->findByReopenHash($hash);

        if (!$watched instanceof WatchedCart || !$watched->reopens($at)) {
            return null;
        }

        return OrderState::Cart === $this->orders->find($watched->orderNumber)?->state() ? $watched->orderNumber : null;
    }

    /**
     * Withdraws the consent of the address a reminder went to, at once — CASL gives ten business days at most —, every
     * time the link is followed. The application asks for a confirmation, or takes the one-click POST of RFC 8058, so
     * that a mail filter that opens the link does not unsubscribe.
     *
     * @return bool whether the token named a reminder whose link still works
     */
    public function unsubscribe(#[SensitiveParameter] string $token, DateTimeImmutable $at): bool
    {
        $hash = SecretToken::hash($token);
        $watched = null === $hash ? null : $this->carts->findByUnsubscribeHash($hash);

        if (!$watched instanceof WatchedCart || !$watched->unsubscribes($at)) {
            return false;
        }

        $this->consents->withdraw($watched->address, ConsentSource::Unsubscribe, \sprintf('Unsubscribe link of the reminder of cart %s.', $watched->orderNumber), $at);

        return true;
    }

    /**
     * Deletes the carts no longer needed, `$limit` at most: those ended without a reminder, and those reminded longer
     * ago than the retention.
     *
     * @return list<string> the order numbers deleted
     */
    public function purge(DateTimeImmutable $at, int $limit = 1_000): array
    {
        $numbers = $this->carts->purgeable($at->modify(\sprintf('-%d days', $this->policy->retentionDays)), max(1, min($limit, 10_000)));

        foreach ($numbers as $number) {
            $this->carts->remove($number);
        }

        return $numbers;
    }

    /**
     * Deletes the consent histories that no longer prove anything, `$limit` at most: those of the addresses whose
     * consent was withdrawn longer ago than the prescription, an erasure's included. A history whose consent still
     * holds is kept: it is the proof the sender must give (CASL, s. 13).
     *
     * @return int how many addresses lost their history
     */
    public function purgeConsents(DateTimeImmutable $at, int $limit = 1_000): int
    {
        return $this->consents->forgetWithdrawnBefore($at->modify(\sprintf('-%d years', $this->policy->consentProofYears)), max(1, min($limit, 10_000)));
    }

    private function sweepLocked(DateTimeImmutable $at, int $limit, LockInterface $lock): SweepResult
    {
        $staleBefore = $at->modify(\sprintf('-%d days', $this->policy->windowDays));
        $sent = [];
        $failed = [];
        $ended = [];

        foreach ($this->carts->due($at->sub(new DateInterval(\sprintf('PT%dM', $this->policy->delayMinutes))), $limit) as $watched) {
            $lock->refresh();
            $end = $watched->lastActivityAt < $staleBefore ? WatchEnd::Stale : $this->obstacle($watched);

            if ($end instanceof WatchEnd) {
                $watched->end($end, $at);
                $this->carts->save($watched);
                $ended[$watched->orderNumber] = $end;

                continue;
            }

            if ($this->remind($watched, $at)) {
                $sent[] = $watched->orderNumber;
            } else {
                $failed[] = $watched->orderNumber;
            }
        }

        return new SweepResult($sent, $failed, $ended);
    }

    private function obstacle(WatchedCart $watched): ?WatchEnd
    {
        $order = $this->orders->find($watched->orderNumber);

        return match (true) {
            OrderState::Cancelled === $order?->state() => WatchEnd::Cancelled,
            OrderState::Cart !== $order?->state() => WatchEnd::NotACart,
            $order->isEmpty() => WatchEnd::Emptied,
            !$this->consentHolds($watched) => WatchEnd::ConsentWithdrawn,
            default => null,
        };
    }

    /**
     * A consent given again covers the carts watched from then on, not those left before the withdrawal.
     */
    private function consentHolds(WatchedCart $watched): bool
    {
        $history = $this->consents->history($watched->address);

        foreach ($history as $record) {
            if (!$record->given && $record->at >= $watched->lastActivityAt) {
                return false;
            }
        }

        return true === array_last($history)?->given;
    }

    private function remind(WatchedCart $watched, DateTimeImmutable $at): bool
    {
        [$reopenToken, $reopenHash] = SecretToken::create();
        [$unsubscribeToken, $unsubscribeHash] = SecretToken::create();
        $reopenUntil = $at->add(new DateInterval(\sprintf('PT%dH', $this->policy->reopenHours)));
        $unsubscribeUntil = $at->modify(\sprintf('+%d days', $this->policy->retentionDays));

        $watched->remind($at, $reopenHash, $reopenUntil, $unsubscribeHash, $unsubscribeUntil);
        $this->carts->save($watched);

        try {
            $this->sender->send(new Reminder($watched->orderNumber, $watched->address, $reopenToken, $reopenUntil, $unsubscribeToken, $unsubscribeUntil, $this->identity, $watched->language));
        } catch (ReminderNotSent) {
            return false;
        }

        return true;
    }
}
