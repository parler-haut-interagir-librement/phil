<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Receipts;
use Phil\CommerceBundle\Domain\Exception\MethodNotOffered;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\Repository\ChannelRepository;
use Phil\CommerceBundle\Domain\ValueObject\Issuer;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A channel's methods and issuer kept in its row, and the services of the container that heed them.
 */
#[CoversClass(PhilCommerceBundle::class)]
final class ChannelSalesTest extends FunctionalTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $this->createSchema($this->entityManager);

        $booth = Channel::create('booth', 'Le Kiosque', Currency::of('CAD'), 'fr_CA');
        $booth->acceptPaymentsBy(['cash']);
        $booth->deliverBy(['pickup']);
        $booth->issueDocumentsAs(Issuer::of('Le Kiosque', ['Stand 12'], ['GST' => '123456789 RT0001'], ['514 555-0100'], 'kiosque'));
        $this->service(ChannelRepository::class, ChannelRepository::class)->add($booth);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    public function testAChannelKeepsItsMethodsAndIssuerInItsRow(): void
    {
        $booth = $this->service(ChannelRepository::class, ChannelRepository::class)->find('booth');

        self::assertNotNull($booth);
        self::assertSame(['cash'], $booth->paymentMethods());
        self::assertSame(['pickup'], $booth->deliveryMethods());
        self::assertSame(['name' => 'Le Kiosque', 'address' => ['Stand 12'], 'tax_numbers' => ['GST' => '123456789 RT0001'], 'contact' => ['514 555-0100'], 'logo' => 'kiosque'], $booth->documentIssuer()?->toArray());
    }

    public function testTheContainersServicesHeedTheChannel(): void
    {
        $modifier = $this->service(OrderModifier::class, OrderModifier::class);
        $order = Order::open('B-1', Currency::of('CAD'));
        $order->changeChannel('booth');

        $modifier->add($order, SellableReference::of('product', 'dice'), 1, PricingContext::of(1, new DateTimeImmutable()));

        try {
            $modifier->chooseDeliveryMethod($order, 'courier');
            self::fail('A delivery method the channel does not offer was chosen.');
        } catch (MethodNotOffered) {
        }

        $modifier->chooseDeliveryMethod($order, 'pickup');
        $modifier->changeTaxZone($order, 'QC');
        $modifier->place($order, new DateTimeImmutable());

        try {
            $this->service(Payments::class, Payments::class)->start($order, 'card', new DateTimeImmutable());
            self::fail('A payment the channel does not accept was started.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('The payment method "card" is not accepted through booth.', $paymentRefused->getMessage());
        }

        $receipts = $this->service(Receipts::class, Receipts::class);
        $receipt = $this->entityManager->wrapInTransaction(static fn (): Receipt => $receipts->issue($order, new DateTimeImmutable()));

        self::assertSame('Le Kiosque', $receipt->issuer->name);
        self::assertSame('kiosque', $receipt->issuer->logo);
    }
}
