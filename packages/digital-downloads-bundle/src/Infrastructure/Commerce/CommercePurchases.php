<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Phil\DigitalDownloadsBundle\Application\Recipient;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\MailAttempt;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The bridge with phil/commerce-bundle: the files of the lines of a paid order are granted to its buyer, and every
 * right of the order is revoked once it is refunded in full or cancelled.
 *
 * - **A line is a download** when the type of its sellable is one of the types given, `download` by default; the
 *   identifier of the sellable is the product of the catalogue.
 * - **A partial refund revokes nothing**: it may pay back a shipping fee or another line, and the buyer keeps what
 *   they still paid for. The application that wants otherwise calls `Downloads::revokeOrder()` itself.
 * - **A line that cannot be granted is logged, never thrown**: the listener runs while the payment is applied, which a
 *   product missing from the catalogue must not undo. The other lines are granted all the same.
 * - **A name that cannot be stamped is left out**, and logged without being written: the PDF carries the address.
 * - **The buyer gets their download page by email** once a line is granted, when the bundle's pages are enabled; an
 *   email the transport refuses, or an address no email can be written to, is logged, never thrown, and the buyer asks
 *   for their page again.
 * - **The rights go when the refund is made**, before the processor confirms it; `Downloads::restoreOrder()` gives them
 *   back when it fails.
 */
final readonly class CommercePurchases
{
    private LoggerInterface $logger;

    /**
     * @param list<string> $sellableTypes the types of sellable whose lines are downloads
     */
    public function __construct(
        private Downloads $downloads,
        private OrderRepository $orders,
        private PaymentRepository $payments,
        private RefundRepository $refunds,
        private Recipients $recipients,
        private array $sellableTypes,
        ?LoggerInterface $logger = null,
        private ?DownloadPages $pages = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Grants the products of the order's download lines, each once whatever its quantity.
     *
     * @return list<Entitlement> the rights the order holds now
     */
    public function purchased(OrderPurchased $event): array
    {
        $order = $this->orders->find($event->orderNumber);
        $products = $order instanceof Order ? $this->products($order) : [];

        if ([] === $products) {
            return [];
        }

        $recipient = $this->recipients->of($event->orderNumber, $event->customer);

        if (!$recipient instanceof Recipient) {
            $this->logger->error('The order {order} sells downloads but has no address to deliver them to.', ['order' => $event->orderNumber]);

            return [];
        }

        $name = $this->stampedName($recipient->name, $event->orderNumber);
        $granted = [];

        foreach ($products as $product) {
            try {
                $granted[] = $this->downloads->grant($event->orderNumber, $recipient->email, $product, $name);
            } catch (InvalidDownload $refused) {
                $this->logger->error('The product {product} of the order {order} was not granted: {reason}', ['product' => $product, 'order' => $event->orderNumber, 'reason' => $refused->getMessage(), 'exception' => $refused]);
            }
        }

        if ([] !== $granted && $this->pages instanceof DownloadPages) {
            new MailAttempt($this->logger)->send(fn (): string => $this->pages->send($recipient->email, $recipient->locale), 'The download page of the order '.$event->orderNumber, ['order' => $event->orderNumber]);
        }

        return $granted;
    }

    /**
     * Revokes the order's rights once its refunds give back all that was captured.
     *
     * @return list<Entitlement> the rights revoked now
     */
    public function refunded(OrderRefunded $event): array
    {
        return $this->isRefundedInFull($event->orderNumber) ? $this->downloads->revokeOrder($event->orderNumber) : [];
    }

    /**
     * Revokes the order's rights: an order cancelled before it was paid holds none.
     *
     * @return list<Entitlement> the rights revoked now
     */
    public function cancelled(OrderCancelled $event): array
    {
        return $this->downloads->revokeOrder($event->orderNumber);
    }

    private function stampedName(?string $name, string $order): ?string
    {
        if (null === $name) {
            return null;
        }

        try {
            return Downloads::stampedName($name, $order);
        } catch (InvalidDownload) {
            $this->logger->warning('The name of the buyer of the order {order} cannot be stamped: the PDF carry the address instead.', ['order' => $order]);

            return null;
        }
    }

    /**
     * @return array<array-key, string> the identifiers of the products, each once
     */
    private function products(Order $order): array
    {
        $products = [];

        foreach ($order->lines() as $line) {
            if (\in_array($line->reference->type, $this->sellableTypes, true)) {
                $products[$line->reference->id] = $line->reference->id;
            }
        }

        return $products;
    }

    /**
     * Whether what went back covers what was captured, summed in the minor units of the order's one currency. A refund
     * is announced once executed, which may be before the processor's notification raises the payment's refunded
     * amount: the executed refunds of a payment count as well, whichever of the two is larger.
     */
    private function isRefundedInFull(string $orderNumber): bool
    {
        $captured = 0;
        $returned = 0;

        foreach ($this->payments->forOrder($orderNumber) as $payment) {
            if (!$payment->wasCaptured()) {
                continue;
            }

            $executed = 0;

            foreach ($this->refunds->refundsOf($payment->id) as $refund) {
                if (RefundState::Executed === $refund->state()) {
                    $executed += $refund->amount->minorUnits;
                }
            }

            $captured += $payment->amount->minorUnits;
            $returned += PaymentState::ChargedBack === $payment->state() ? $payment->amount->minorUnits : max($payment->refunded->minorUnits, $executed);
        }

        return $captured > 0 && $returned >= $captured;
    }
}
