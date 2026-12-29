<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\Contract\PaymentLinkRepository;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\PaymentLink;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\Money\Currency;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The core's stores in memory, a clock that stands still, a gateway that answers by method — `redirect`, `inline`,
 * `offline`, `refused` (a refusal of the core), `down` (a processor out of reach) — and a unit of work that counts its
 * commits. As a resolver it still sells the dice of each cart, so a review finds the line sold.
 */
final class InMemoryCommerce implements OrderRepository, PaymentLinkRepository, UnitOfWork, ClockInterface, SellableResolver
{
    /** @var array<string, Order> */
    public array $orders = [];

    /** @var list<PaymentLink> */
    public array $links = [];

    public int $commits = 0;

    public readonly PaymentRepository $payments;

    public readonly PaymentGateway $gateway;

    public function __construct(
        public DateTimeImmutable $now = new DateTimeImmutable('2026-12-08 20:00:00 UTC'),
    ) {
        $this->payments = new class implements PaymentRepository {
            /** @var list<Payment> */
            public array $stored = [];

            #[Override]
            public function find(string $id): ?Payment
            {
                return array_find($this->stored, static fn (Payment $payment): bool => $payment->id === $id);
            }

            #[Override]
            public function findByExternalReference(string $method, string $externalReference): ?Payment
            {
                return null;
            }

            #[Override]
            public function forOrder(string $orderNumber): array
            {
                return array_values(array_filter($this->stored, static fn (Payment $payment): bool => $payment->orderNumber === $orderNumber));
            }

            #[Override]
            public function add(Payment $payment): void
            {
                $this->stored[] = $payment;
            }
        };
        $this->gateway = new class implements PaymentGateway {
            #[Override]
            public function supports(string $method): bool
            {
                return \in_array($method, ['redirect', 'inline', 'offline', 'refused', 'down'], true);
            }

            #[Override]
            public function start(Payment $payment, Order $order): PaymentStart
            {
                return match ($payment->method) {
                    'redirect' => PaymentStart::of('pay_'.$payment->id, 'https://pay.example/'.$payment->id),
                    'inline' => PaymentStart::of('pay_'.$payment->id, null, 'secret'),
                    'refused' => throw PaymentRefused::orderNotPlaced($order->number),
                    'down' => throw new RuntimeException('The processor is out of reach.'),
                    default => PaymentStart::of('pay_'.$payment->id),
                };
            }

            #[Override]
            public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
            {
            }

            #[Override]
            public function read(string $payload, array $headers): PaymentNotification
            {
                throw InvalidNotification::because('No notification in these tests.');
            }
        };
    }

    public static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }

    /**
     * A cart of one line of dice at 12.00, stored.
     */
    public function cart(string $number = 'SHOP-1'): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $order->add($this->dice(), 1, self::cad(1200));
        $this->orders[$number] = $order;

        return $order;
    }

    #[Override]
    public function supports(string $type): bool
    {
        return 'product' === $type;
    }

    #[Override]
    public function resolve(SellableReference $reference): ?Sellable
    {
        return 'dice' === $reference->id ? $this->dice() : null;
    }

    public function placed(string $number = 'SHOP-1'): Order
    {
        $order = $this->cart($number);
        $order->place($this->now);

        return $order;
    }

    #[Override]
    public function find(string $number): ?Order
    {
        return $this->orders[$number] ?? null;
    }

    #[Override]
    public function add(Order $order): void
    {
        $this->orders[$order->number] = $order;
    }

    #[Override]
    public function findPaymentLinkByTokenHash(string $tokenHash): ?PaymentLink
    {
        return array_find($this->links, static fn (PaymentLink $link): bool => $link->tokenHash() === $tokenHash);
    }

    #[Override]
    public function paymentLinksOf(string $orderNumber): array
    {
        return array_values(array_filter($this->links, static fn (PaymentLink $link): bool => $link->orderNumber === $orderNumber));
    }

    #[Override]
    public function addPaymentLink(PaymentLink $link): void
    {
        $this->links[] = $link;
    }

    #[Override]
    public function commit(): void
    {
        ++$this->commits;
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        $result = $work();
        $this->commit();

        return $result;
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    private function dice(): Sellable
    {
        return Sellable::of(SellableReference::of('product', 'dice'), 'Dice', self::cad(1200), 'goods');
    }
}
