<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Domain\Values;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Terms::class)]
#[CoversClass(Values::class)]
final class TermsTest extends TestCase
{
    public function testTheDefaultsLimitNothing(): void
    {
        self::assertSame(['max_uses' => null, 'customer' => null, 'first_purchase_only' => false, 'starts_at' => null, 'ends_at' => null, 'budget' => null, 'budget_currency' => null, 'label' => null, 'once_per_customer' => false], new Terms()->toArray());
    }

    public function testTermsAreReadBackAsTheyWereWritten(): void
    {
        $terms = new Terms(5, 'member-1', true, Shop::at('2026-12-01 05:00:00 UTC'), Shop::at('2026-12-31 23:59:59 -05:00'), Shop::cad(10_000), 'Partner: café', true);
        $array = json_decode(json_encode($terms->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($array);

        self::assertSame(['max_uses' => 5, 'customer' => 'member-1', 'first_purchase_only' => true, 'starts_at' => '2026-12-01T05:00:00Z', 'ends_at' => '2027-01-01T04:59:59Z', 'budget' => 10_000, 'budget_currency' => 'CAD', 'label' => 'Partner: café', 'once_per_customer' => true], $array);
        $read = Terms::fromArray($array);
        self::assertSame($terms->toArray(), $read->toArray());
        self::assertSame('UTC', $read->endsAt?->getTimezone()->getName());
        self::assertEquals(Shop::at('2027-01-01 04:59:59 UTC'), $read->endsAt);
        self::assertEquals(Shop::cad(10_000), $read->budget);
        self::assertEquals(new Terms(), Terms::fromArray(new Terms()->toArray()));
    }

    public function testTermsWrittenBeforeTheLimitOncePerCustomerLimitNothingMore(): void
    {
        $written = new Terms(5)->toArray();
        unset($written['once_per_customer']);

        self::assertFalse(Terms::fromArray($written)->oncePerCustomer);
    }

    public function testALimitOncePerCustomerThatIsNotABooleanIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"once_per_customer" is not a boolean.'));

        Terms::fromArray(['once_per_customer' => 1] + new Terms()->toArray());
    }

    public function testTermsForOneCustomerKeepTheirOtherLimits(): void
    {
        $terms = new Terms(5, 'member-1', true, Shop::at('2026-12-01 05:00:00 UTC'), Shop::at('2026-12-31 05:00:00 UTC'), Shop::cad(10_000), 'Mailing', true);

        self::assertEquals(new Terms(5, 'member-2', true, Shop::at('2026-12-01 05:00:00 UTC'), Shop::at('2026-12-31 05:00:00 UTC'), Shop::cad(10_000), 'Mailing', true), $terms->forCustomer('member-2'));
        self::assertEquals(new Terms(customer: 'member-2'), new Terms()->forCustomer('member-2'));
    }

    public function testTheLimitsOfTerms(): void
    {
        self::assertSame(1, new Terms(1)->maxUses);
        self::assertSame(str_repeat('c', 128), new Terms(customer: str_repeat('c', 128))->customer);
        self::assertSame(str_repeat('é', 64), new Terms(label: str_repeat('é', 64))->label);
        self::assertEquals(Shop::cad(1), new Terms(budget: Shop::cad(1))->budget);
        self::assertNotNull(new Terms(startsAt: Shop::at('2026-12-05 10:00:00 UTC'), endsAt: Shop::at('2026-12-05 10:00:01 UTC'))->endsAt);
        self::assertNotNull(new Terms(startsAt: Shop::at('2026-12-05 10:00:00 UTC'))->startsAt);
        self::assertNotNull(new Terms(endsAt: Shop::at('2026-12-05 10:00:00 UTC'))->endsAt);
    }

    #[TestWith([0, 'A code allows one use or more; 0 does not.'])]
    #[TestWith([-1, 'A code allows one use or more; -1 does not.'])]
    public function testAMaximumOfUsesBelowOneIsRefused(int $maxUses, string $reason): void
    {
        $this->expectExceptionObject(InvalidCoupon::because($reason));

        new Terms($maxUses);
    }

    #[TestWith([''])]
    #[TestWith(['ccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc'])]
    public function testACustomerThatCannotBeNamedIsRefused(string $customer): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The customer of a code is named by 1 to 128 bytes.'));

        new Terms(customer: $customer);
    }

    #[TestWith(['2026-12-05 10:00:00 UTC'])]
    #[TestWith(['2026-12-05 09:00:00 UTC'])]
    public function testACodeThatClosesBeforeItOpensIsRefused(string $endsAt): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('A code closes after it opens.'));

        new Terms(startsAt: Shop::at('2026-12-05 10:00:00 UTC'), endsAt: Shop::at($endsAt));
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    public function testABudgetThatIsNotPositiveIsRefused(int $cents): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The budget of a code is a positive amount.'));

        new Terms(budget: Shop::cad($cents));
    }

    #[TestWith([''])]
    #[TestWith(['ééééééééééééééééééééééééééééééééééééééééééééééééééééééééééééééééé'])]
    #[TestWith(["\xC3"])]
    public function testALabelThatCannotBeIsRefused(string $label): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The label of a code holds 1 to 64 characters.'));

        new Terms(label: $label);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[TestWith([['max_uses' => '5'], '"max_uses" is not an integer.'])]
    #[TestWith([['customer' => 5], '"customer" is not text.'])]
    #[TestWith([['first_purchase_only' => 1], '"first_purchase_only" is not a boolean.'])]
    #[TestWith([['starts_at' => '2026-12-05'], '"starts_at" is not a date.'])]
    #[TestWith([['ends_at' => '2026-12-05T10:00:00Z '], '"ends_at" is not a date.'])]
    #[TestWith([['budget' => 100, 'budget_currency' => null], '"budget_currency" is not text.'])]
    public function testAChangedRowIsRefused(array $values, string $reason): void
    {
        $this->expectExceptionObject(InvalidCoupon::because($reason));

        Terms::fromArray([...new Terms()->toArray(), ...$values]);
    }

    public function testAMissingValueIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"first_purchase_only" is not a boolean.'));

        Terms::fromArray([]);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    #[TestWith([['list' => 'a']])]
    #[TestWith([['list' => ['a' => 'b']]])]
    #[TestWith([['list' => ['a', 1]]])]
    #[TestWith([[]])]
    public function testAListOfTextIsAListOfTextOnly(array $values): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"list" is not a list of text.'));

        Values::strings($values, 'list');
    }

    public function testValuesAreReadAsTheyAre(): void
    {
        self::assertSame(['a', 'b'], Values::strings(['list' => ['a', 'b']], 'list'));
        self::assertSame(5, Values::int(['n' => 5], 'n'));
        self::assertSame('s', Values::string(['s' => 's'], 's'));
        self::assertTrue(Values::bool(['b' => true], 'b'));
        self::assertSame([], Values::strings(['list' => []], 'list'));
        self::assertNull(Values::nullableInt([], 'n'));
        self::assertSame(0, Values::nullableInt(['n' => 0], 'n'));
        self::assertNull(Values::nullableString([], 's'));
        self::assertSame('', Values::nullableString(['s' => ''], 's'));
        self::assertNull(Values::nullableDate([], 'd'));
        self::assertNull(Values::date(null));
        self::assertSame('2026-12-05T15:00:00Z', Values::date(Shop::at('2026-12-05 10:00:00 -05:00')));
        self::assertEquals(Shop::at('2026-12-05 15:00:00 UTC'), Values::dateTime(['d' => '2026-12-05T15:00:00Z'], 'd'));
        self::assertSame('000000', Values::dateTime(['d' => '2026-12-05T10:00:00Z'], 'd')->format('u'));
    }
}
