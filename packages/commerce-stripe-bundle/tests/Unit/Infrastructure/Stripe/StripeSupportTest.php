<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Stripe;

use InvalidArgumentException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeAmount;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeIds;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeObject;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripeAmount::class)]
#[CoversClass(StripeIds::class)]
#[CoversClass(StripeObject::class)]
final class StripeSupportTest extends TestCase
{
    public function testTheFieldsOfAnAmount(): void
    {
        self::assertSame(['amount' => 1500, 'currency' => 'cad'], StripeAmount::fields(Money::of(1500, Currency::of('CAD'))));
        self::assertSame(['amount' => 1, 'currency' => 'jpy'], StripeAmount::fields(Money::of(1, Currency::of('JPY'))));
        self::assertSame(['amount' => 1000, 'currency' => 'kwd'], StripeAmount::fields(Money::of(1000, Currency::of('KWD'))));
    }

    #[DataProvider('refusedAmounts')]
    public function testARefusedAmount(Money $money, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        StripeAmount::fields($money);
    }

    /**
     * @return iterable<string, array{Money, string}>
     */
    public static function refusedAmounts(): iterable
    {
        yield 'zero' => [Money::zero(Currency::of('CAD')), 'Stripe is asked for positive amounts only.'];
        yield 'negative' => [Money::of(-1, Currency::of('CAD')), 'Stripe is asked for positive amounts only.'];
        yield 'krónur' => [Money::of(100, Currency::of('ISK')), 'Stripe counts ISK otherwise than in its minor units: this adapter does not charge it.'];
        yield 'shillings' => [Money::of(100, Currency::of('UGX')), 'Stripe counts UGX otherwise'];
    }

    public function testReadingAnAmount(): void
    {
        self::assertTrue(Money::of(500, Currency::of('CAD'))->equals(StripeAmount::read(500, 'cad') ?? Money::zero(Currency::of('USD'))));
        self::assertTrue(Money::of(1, Currency::of('EUR'))->equals(StripeAmount::read(1, 'eur') ?? Money::zero(Currency::of('USD'))));
        self::assertNull(StripeAmount::read(null, 'cad'));
        self::assertNull(StripeAmount::read(500, null));
        self::assertNull(StripeAmount::read(0, 'cad'));
        self::assertNull(StripeAmount::read(500, 'CAD'));
        self::assertNull(StripeAmount::read(500, 'cadd'));
        self::assertNull(StripeAmount::read(500, 'isk'));
        self::assertNull(StripeAmount::read(500, 'ugx'));
        self::assertNull(StripeAmount::read(500, 'zzz'));
        self::assertNull(StripeAmount::read(500, "cad\n"));
        self::assertNull(StripeAmount::read(500, 'xcad'));
    }

    public function testIds(): void
    {
        self::assertTrue(StripeIds::is('pi_3QTestOnline0001', 'pi_'));
        self::assertTrue(StripeIds::is('cs_test_a1TestSession0001', 'cs_'));
        self::assertTrue(StripeIds::is('pi_'.str_repeat('a', 240), 'pi_'));
        self::assertFalse(StripeIds::is('pi_'.str_repeat('a', 241), 'pi_'));
        self::assertFalse(StripeIds::is('pi_3QTestOnline0001', 'cs_'));
        self::assertFalse(StripeIds::is('pi_', 'pi_'));
        self::assertFalse(StripeIds::is('pi_3Q/../x', 'pi_'));
        self::assertFalse(StripeIds::is("pi_3Q\n", 'pi_'));
        self::assertFalse(StripeIds::is('Pi_3Q', 'Pi_'));
        self::assertTrue(StripeIds::is('evt_1Q', 'evt_'));
        self::assertTrue(StripeIds::is('abcdefghij_1', 'abcdefghij_'));
        self::assertFalse(StripeIds::is('abcdefghijk_1', 'abcdefghijk_'));
        self::assertSame('tmr_TestReader0001', StripeIds::check('tmr_TestReader0001', 'tmr_'));
    }

    public function testACheckedIdOfAnotherKind(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A Stripe id starting with "tmr_", then letters, digits or "_", is expected.');

        StripeIds::check('../v1/charges', 'tmr_');
    }

    public function testAnObjectReadFieldByField(): void
    {
        $object = new StripeObject([
            'id' => 'pi_3QTestOnline0001',
            'amount' => 1500,
            'livemode' => false,
            'metadata' => ['phil_payment' => 'p-1'],
            'payment_intent' => ['id' => 'pi_3QExpanded0001', 'object' => 'payment_intent'],
            'latest_charge' => 'ch_3QTestCharge0001',
            'count' => '3',
        ]);

        self::assertSame('pi_3QTestOnline0001', $object->string('id'));
        self::assertNull($object->string('amount'));
        self::assertNull($object->string('missing'));
        self::assertSame(1500, $object->int('amount'));
        self::assertNull($object->int('count'));
        self::assertFalse($object->bool('livemode'));
        self::assertNull($object->bool('amount'));
        self::assertSame('p-1', $object->object('metadata')->string('phil_payment'));
        self::assertNull($object->object('id')->string('phil_payment'));
        self::assertSame('pi_3QExpanded0001', $object->id('payment_intent', 'pi_'));
        self::assertSame('ch_3QTestCharge0001', $object->id('latest_charge', 'ch_'));
        self::assertNull($object->id('latest_charge', 'pi_'));
        self::assertNull($object->id('amount', 'pi_'));
        self::assertNull($object->id('metadata', 'pi_'));
        self::assertSame([], $object->data());
    }

    public function testTheDataOfAList(): void
    {
        $list = new StripeObject(['object' => 'list', 'data' => ['x' => ['id' => 'cs_1'], 'not an object', ['id' => 'cs_2']]]);

        self::assertSame(['cs_1', 'cs_2'], array_map(static fn (StripeObject $item): ?string => $item->string('id'), $list->data()));
        self::assertSame([0, 1], array_keys($list->data()));
        self::assertSame([], new StripeObject(['data' => 'none'])->data());
    }
}
