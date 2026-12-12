<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Domain;

use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(Audience::class)]
#[CoversClass(Shopper::class)]
#[CoversClass(Product::class)]
final class ReservedSaleTest extends TestCase
{
    public function testAnAudienceAdmitsItsGroupsAndItsCustomers(): void
    {
        $audience = Audience::of(['club', 'club', 'press'], ['c-1', 'c-2', 'c-1']);

        self::assertSame(['club', 'press'], $audience->groups);
        self::assertSame(['c-1', 'c-2'], $audience->customers);
        self::assertFalse($audience->announced);
        self::assertTrue($audience->admits(Shopper::of(null, ['press'])));
        self::assertTrue($audience->admits(Shopper::of('c-2')));
        self::assertTrue($audience->admits(Shopper::of('c-9', ['staff', 'club'])));
        self::assertFalse($audience->admits(Shopper::of('c-9', ['staff'])));
        self::assertFalse($audience->admits(Shopper::guest()));
        self::assertFalse(Audience::of(customers: ['c-1'])->admits(Shopper::of(null, ['c-1'])));
        self::assertFalse(Audience::of(['c-1'])->admits(Shopper::of('c-1')));
    }

    public function testAShopperJoinsTheGroupsAnInvitationOpens(): void
    {
        $shopper = Shopper::of('c-9', ['staff']);
        $invited = $shopper->joining(['club', 'staff', 'press']);

        self::assertSame('c-9', $invited->customer);
        self::assertSame(['staff', 'club', 'press'], $invited->groups);
        self::assertSame(['staff'], $shopper->groups);
        self::assertTrue(Audience::of(['club'])->admits($invited));
        self::assertNull(Shopper::guest()->customer);
        self::assertSame([], Shopper::guest()->groups);
    }

    public function testTheOthersSeeNothingUnlessTheSaleIsAnnounced(): void
    {
        $offer = Offer::of(Visibility::Unlisted, true, true);

        self::assertEquals(Offer::hidden(), Audience::of(['club'])->restrict($offer, Shopper::guest()));
        self::assertEquals($offer, Audience::of(['club'])->restrict($offer, Shopper::of(null, ['club'])));
        self::assertEquals(Offer::of(Visibility::Unlisted, false, true), Audience::of(['club'], announced: true)->restrict($offer, Shopper::guest()));
        self::assertEquals(Offer::of(Visibility::Listed, false, false), Audience::of(['club'], announced: true)->restrict(Offer::of(Visibility::Listed, false, false), Shopper::guest()));
        self::assertEquals(Offer::hidden(), Audience::of(['club'], announced: true)->restrict(Offer::hidden(), Shopper::guest()));
    }

    public function testAnAudienceIsWrittenAndReadBack(): void
    {
        $audience = Audience::of(['club'], ['c-1'], true);

        self::assertSame(['groups' => ['club'], 'customers' => ['c-1'], 'announced' => true], $audience->toArray());
        self::assertEquals($audience, Audience::fromArray($audience->toArray()));
        self::assertEquals(Audience::of(['club', 'press']), Audience::fromArray(['groups' => ['club', 3, 'press'], 'customers' => [4], 'announced' => false]));
        self::assertSame(['c-1', 'c-2'], Audience::of(customers: ['c-1', 'c-1', 'c-2'])->customers);
        self::assertSame(['club', 'press'], Audience::of(['club', 'club', 'press'])->groups);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadableAudiences(): iterable
    {
        yield 'not an array' => ['club'];
        yield 'no groups' => [['customers' => ['c-1'], 'announced' => false]];
        yield 'groups not a list' => [['groups' => 'club', 'customers' => [], 'announced' => false]];
        yield 'no customers' => [['groups' => ['club'], 'announced' => false]];
        yield 'customers not a list' => [['groups' => ['club'], 'customers' => 'c-1', 'announced' => false]];
        yield 'no announcement' => [['groups' => ['club'], 'customers' => []]];
        yield 'announcement not a flag' => [['groups' => ['club'], 'customers' => [], 'announced' => 1]];
        yield 'empty' => [['groups' => [], 'customers' => [], 'announced' => false]];
        yield 'a group no longer valid' => [['groups' => ['the club'], 'customers' => [], 'announced' => false]];
    }

    #[DataProvider('unreadableAudiences')]
    public function testAnUnreadableAudienceIsNone(mixed $data): void
    {
        self::assertNull(Audience::fromArray($data));
    }

    public function testNobodyIsAdmittedToAnAudienceOfNobody(): void
    {
        $nobody = Audience::nobody();

        self::assertSame([[], [], false], [$nobody->groups, $nobody->customers, $nobody->announced]);
        self::assertFalse($nobody->admits(Shopper::of('c-1', ['club'])));
        self::assertEquals(Offer::hidden(), $nobody->restrict(Offer::full(), Shopper::of('c-1', ['club'])));
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, string}>
     */
    public static function invalidAudiences(): iterable
    {
        yield 'empty' => [[], [], 'An audience names a group or a customer: a sale reserved to nobody sells nothing.'];
        yield 'blank group' => [[''], [], '"" is not a customer group: 1 to 64 visible ASCII characters.'];
        yield 'group with a space' => [['the club'], [], '"the club" is not a customer group'];
        yield 'group too long' => [[str_repeat('g', 65)], [], 'is not a customer group'];
        yield 'group with a newline' => [["club\n"], [], 'is not a customer group'];
        yield 'customer as an email' => [[], ['ann@example.com'], 'is not the stable identifier of a customer'];
        yield 'too many groups' => [array_map(static fn (int $i): string => 'g'.$i, range(1, 51)), [], 'An audience names 50 groups and 500 customers at most.'];
        yield 'too many customers' => [[], array_map(static fn (int $i): string => 'c'.$i, range(1, 501)), 'An audience names 50 groups and 500 customers at most.'];
    }

    /**
     * @param list<string> $groups
     * @param list<string> $customers
     */
    #[DataProvider('invalidAudiences')]
    public function testAnInvalidAudienceIsRefused(array $groups, array $customers, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        Audience::of($groups, $customers);
    }

    public function testTheBoundsOfAnAudienceAreAccepted(): void
    {
        $audience = Audience::of(array_map(static fn (int $i): string => 'g'.$i, range(1, 50)), array_map(static fn (int $i): string => 'c'.$i, range(1, 500)));

        self::assertCount(50, $audience->groups);
        self::assertCount(500, $audience->customers);
        self::assertSame([str_repeat('g', 64)], Audience::of([str_repeat('g', 64)])->groups);
    }

    public function testAShopperIsRefusedTooManyGroupsOrAnEmail(): void
    {
        self::assertCount(50, Shopper::of(null, array_map(static fn (int $i): string => 'g'.$i, range(1, 50)))->groups);

        try {
            Shopper::of(null, array_map(static fn (int $i): string => 'g'.$i, range(1, 51)));
            self::fail('Fifty-one groups are refused.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('A shopper belongs to 50 groups at most.', $invalidValue->getMessage());
        }

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('is not the stable identifier of a customer');

        Shopper::of('ann@example.com');
    }

    public function testAShopperJoiningTooManyGroupsIsRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A shopper belongs to 50 groups at most.');

        Shopper::of(null, array_map(static fn (int $i): string => 'g'.$i, range(1, 50)))->joining(['one-more']);
    }

    public function testAProductIsReservedThenOpenedAgain(): void
    {
        $product = Product::create('DICE', ProductKind::Physical, 'Dice', Money::of(500, Currency::of('CAD')), 'goods');
        self::assertNull($product->audience());

        $product->reserveFor(Audience::of(['club'], announced: true));
        self::assertEquals(Audience::of(['club'], announced: true), $product->audience());

        $product->reserveFor(null);
        self::assertNull($product->audience());
    }

    public function testAProductWhoseStoredAudienceIsUnreadableAdmitsNobody(): void
    {
        $product = Product::create('DICE', ProductKind::Physical, 'Dice', Money::of(500, Currency::of('CAD')), 'goods');
        new ReflectionProperty(Product::class, 'audience')->setValue($product, ['groups' => 'club']);

        self::assertEquals(Audience::nobody(), $product->audience());
    }
}
