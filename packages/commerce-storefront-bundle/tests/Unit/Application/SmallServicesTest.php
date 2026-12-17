<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use LogicException;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\ConfiguredTaxZones;
use Phil\CommerceStorefrontBundle\Application\NoDeliveryOptions;
use Phil\CommerceStorefrontBundle\Application\RandomOrderNumbers;
use Phil\CommerceStorefrontBundle\Application\UserIdentifierAccounts;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The defaults of the ports: random order numbers, tax zones by country and region, the user identifier as the
 * customer, no delivery to choose.
 */
#[CoversClass(RandomOrderNumbers::class)]
#[CoversClass(ConfiguredTaxZones::class)]
#[CoversClass(UserIdentifierAccounts::class)]
#[CoversClass(NoDeliveryOptions::class)]
final class SmallServicesTest extends TestCase
{
    public function testOrderNumbersAreRandomAndPrefixed(): void
    {
        $numbers = new RandomOrderNumbers();
        $first = $numbers->next('web');

        self::assertMatchesRegularExpression('/^W-[0-9A-F]{20}$/D', $first);
        self::assertNotSame($first, $numbers->next('web'));
        self::assertMatchesRegularExpression('/^SHOP[0-9A-F]{20}$/D', new RandomOrderNumbers('SHOP')->next('web'));
    }

    public function testATaxZoneIsLookedUpByRegionThenCountry(): void
    {
        $zones = new ConfiguredTaxZones(['CA-QC' => 'QC', 'CA' => 'CA']);

        self::assertSame('QC', $zones->zoneOf($this->address('CA', 'qc')));
        self::assertSame('CA', $zones->zoneOf($this->address('CA', 'ON')));
        self::assertSame('CA', $zones->zoneOf($this->address('CA', null)));
        self::assertNull($zones->zoneOf($this->address('FR', 'IDF')));
        self::assertNull(new ConfiguredTaxZones()->zoneOf($this->address('CA', 'QC')));
    }

    public function testTheUserIdentifierIsTheCustomer(): void
    {
        $accounts = new UserIdentifierAccounts();

        self::assertSame('ada', $accounts->customerOf('ada'));
        self::assertNull($accounts->customerOf(''));
        self::assertFalse($accounts->registers());

        $this->expectException(LogicException::class);
        $accounts->register(EmailAddress::of('a@example.com'), $this->address('CA', null));
    }

    public function testNoDeliveryToChoose(): void
    {
        self::assertSame([], new NoDeliveryOptions()->for(Order::open('W-1', Currency::of('CAD'))));
    }

    private function address(string $country, ?string $region): ShippingAddress
    {
        return ShippingAddress::of('Ada', '1 Main', null, 'X', $region, null, $country);
    }
}
