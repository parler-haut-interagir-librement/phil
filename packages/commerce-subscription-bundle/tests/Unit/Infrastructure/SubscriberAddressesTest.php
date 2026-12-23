<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Address\Address;
use Phil\Address\AddressField;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\DeliveryAddress;
use Phil\CommerceSubscriptionBundle\Infrastructure\BenefitDeliverables\SubscriberAddresses;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\InMemorySubscriptions;
use Phil\CommerceSubscriptionBundle\Tests\Unit\Support\Offers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubscriberAddresses::class)]
final class SubscriberAddressesTest extends TestCase
{
    private InMemorySubscriptions $subscriptions;

    private SubscriberAddresses $addresses;

    protected function setUp(): void
    {
        $this->subscriptions = new InMemorySubscriptions();
        $this->addresses = new SubscriberAddresses($this->subscriptions);
    }

    public function testEachMemberWithAnAddressIsAnsweredInOneRead(): void
    {
        $this->subscribe('account-1', 'Montréal');
        $this->subscribe('account-2', null);
        $this->subscribe('account-3', 'Québec');
        $this->subscribe('account-4', 'Gatineau');

        self::assertSame(['account-1' => 'Montréal', 'account-3' => 'Québec'], $this->localities('account-1', 'account-2', 'account-3', 'account-5'));
        self::assertSame(['account-1' => 1, 'account-2' => 1, 'account-3' => 1, 'account-5' => 1], $this->subscriptions->reads);
    }

    public function testASubscriptionWithoutAnAddressHidesNoOther(): void
    {
        $this->subscribe('account-1', 'Montréal');
        $this->subscribe('account-1', null);

        self::assertSame(['account-1' => 'Montréal'], $this->localities('account-1'));
    }

    public function testTheNewestSubscriptionThatGrantsAccessAnswers(): void
    {
        $this->subscribe('account-1', 'Montréal');
        $this->subscribe('account-1', 'Québec');
        $this->ended('account-1', 'Gatineau');
        // Never paid: the member receives nothing for it yet.
        $this->subscribe('account-1', 'Laval', Offers::team());

        self::assertSame(['account-1' => 'Québec'], $this->localities('account-1'));
    }

    public function testAnEndedSubscriptionShipsWhatIsStillOwed(): void
    {
        $this->ended('account-1', 'Montréal');
        $this->ended('account-1', 'Québec');

        self::assertSame(['account-1' => 'Québec'], $this->localities('account-1'));
    }

    public function testNumericIdentifiersStayTheKeys(): void
    {
        $this->subscribe('42', 'Montréal');
        $this->ended('7', 'Québec');

        self::assertSame([42 => 'Montréal', 7 => 'Québec'], $this->localities('42', '7'));
    }

    private function subscribe(string $subscriber, ?string $locality, ?Offer $offer = null): Subscription
    {
        $subscription = Subscription::start($offer ?? Offers::free(), $subscriber, new DateTimeImmutable('2026-01-01T10:00:00+00:00'));

        if (null !== $locality) {
            $subscription->shipTo(DeliveryAddress::of(Address::of('CA', ['locality' => $locality]), 'post'));
        }

        $this->subscriptions->add($subscription);

        return $subscription;
    }

    private function ended(string $subscriber, string $locality): void
    {
        $this->subscribe($subscriber, $locality, Offers::team())->abandon(new DateTimeImmutable('2026-02-01T10:00:00+00:00'));
    }

    /**
     * @return array<array-key, string|null> the locality of each address, by member
     */
    private function localities(string ...$members): array
    {
        return array_map(static fn (Address $address): ?string => $address->get(AddressField::Locality), $this->addresses->addressesOf(array_values($members)));
    }
}
