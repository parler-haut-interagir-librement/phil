<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure\PayPal;

use InvalidArgumentException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalAmount;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalIds;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalObject;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayPalAmount::class)]
#[CoversClass(PayPalIds::class)]
#[CoversClass(PayPalObject::class)]
#[CoversClass(PayPalEnvironment::class)]
final class PayPalValuesTest extends TestCase
{
    public function testAnAmountIsWrittenAsADecimalOfItsCurrency(): void
    {
        self::assertSame(['currency_code' => 'CAD', 'value' => '12.34'], PayPalAmount::fields(Money::of(1234, Currency::of('CAD'))));
        self::assertSame(['currency_code' => 'USD', 'value' => '0.05'], PayPalAmount::fields(Money::of(5, Currency::of('USD'))));
        self::assertSame(['currency_code' => 'JPY', 'value' => '1200'], PayPalAmount::fields(Money::of(1200, Currency::of('JPY'))));
    }

    /**
     * @return iterable<string, array{Money, string}>
     */
    public static function refusedAmounts(): iterable
    {
        yield 'zero' => [Money::zero(Currency::of('CAD')), 'PayPal is asked for positive amounts only.'];
        yield 'negative' => [Money::of(-1, Currency::of('CAD')), 'PayPal is asked for positive amounts only.'];
        yield 'the forint, which PayPal counts without decimals' => [Money::of(1000, Currency::of('HUF')), 'PayPal is not asked for HUF: this adapter takes AUD, BRL, CAD'];
        yield 'the New Taiwan dollar' => [Money::of(1000, Currency::of('TWD')), 'PayPal is not asked for TWD'];
        yield 'a currency PayPal does not take' => [Money::of(1000, Currency::of('ZAR')), 'PayPal is not asked for ZAR'];
    }

    #[DataProvider('refusedAmounts')]
    public function testAnAmountPayPalIsNotAskedForIsRefused(Money $amount, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        PayPalAmount::fields($amount);
    }

    public function testAnAmountIsRead(): void
    {
        self::assertTrue(Money::of(1234, Currency::of('CAD'))->equals(PayPalAmount::read(new PayPalObject(['currency_code' => 'CAD', 'value' => '12.34'])) ?? self::fail('Read.')));
        self::assertTrue(Money::of(1200, Currency::of('CAD'))->equals(PayPalAmount::read(new PayPalObject(['currency_code' => 'CAD', 'value' => '12'])) ?? self::fail('Read.')));
        self::assertTrue(Money::of(1200, Currency::of('CAD'))->equals(PayPalAmount::read(new PayPalObject(['currency_code' => 'CAD', 'value' => '12.0'])) ?? self::fail('Read.')));
        self::assertTrue(Money::of(1200, Currency::of('JPY'))->equals(PayPalAmount::read(new PayPalObject(['currency_code' => 'JPY', 'value' => '1200'])) ?? self::fail('Read.')));
        self::assertTrue(Money::of(999_999_999_999_999_99, Currency::of('USD'))->equals(PayPalAmount::read(new PayPalObject(['currency_code' => 'USD', 'value' => '999999999999999.99'])) ?? self::fail('Read.')));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unreadAmounts(): iterable
    {
        yield 'no currency' => [['value' => '12.34']];
        yield 'no value' => [['currency_code' => 'CAD']];
        yield 'a number' => [['currency_code' => 'CAD', 'value' => 12.34]];
        yield 'zero' => [['currency_code' => 'CAD', 'value' => '0.00']];
        yield 'negative' => [['currency_code' => 'CAD', 'value' => '-1.00']];
        yield 'three decimals' => [['currency_code' => 'CAD', 'value' => '1.001']];
        yield 'a decimal of the yen' => [['currency_code' => 'JPY', 'value' => '12.5']];
        yield 'a line feed' => [['currency_code' => 'CAD', 'value' => "12.34\n"]];
        yield 'a leading sign' => [['currency_code' => 'CAD', 'value' => '+12.34']];
        yield 'sixteen digits' => [['currency_code' => 'CAD', 'value' => '1000000000000000']];
        yield 'a currency in lowercase' => [['currency_code' => 'cad', 'value' => '12.34']];
        yield 'the forint' => [['currency_code' => 'HUF', 'value' => '1000']];
        yield 'a dot without decimals' => [['currency_code' => 'CAD', 'value' => '12.']];
        yield 'a dot first' => [['currency_code' => 'CAD', 'value' => '.5']];
    }

    /**
     * @param array<string, mixed> $amount
     */
    #[DataProvider('unreadAmounts')]
    public function testAnAmountNotOfPayPalsShapeIsNotRead(array $amount): void
    {
        self::assertNull(PayPalAmount::read(new PayPalObject($amount)));
    }

    public function testIdsAreLettersDigitsAndDashes(): void
    {
        self::assertTrue(PayPalIds::is('5O190127TN364715T'));
        self::assertTrue(PayPalIds::is('WH-58D329510W468432D-8HN650336L201105X'));
        self::assertTrue(PayPalIds::is(str_repeat('a', 64)));
        self::assertFalse(PayPalIds::is(str_repeat('a', 65)));
        self::assertFalse(PayPalIds::is(''));
        self::assertFalse(PayPalIds::is("A\n"));
        self::assertFalse(PayPalIds::is('A/B'));
        self::assertFalse(PayPalIds::is('A_B'));
        self::assertSame('ABC', PayPalIds::check('ABC'));
    }

    public function testAnIdOfAnotherShapeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A PayPal id is 1 to 64 letters, digits or "-".');

        PayPalIds::check('../orders');
    }

    public function testAnObjectIsReadFieldByField(): void
    {
        $object = new PayPalObject([
            'id' => 'ABC',
            'bad_id' => 'A/B',
            'number' => 12,
            'text' => '12',
            'child' => ['id' => 'CHILD'],
            'list' => [['id' => 'ONE'], 'two', ['id' => 'THREE']],
            'links' => ['x', ['rel' => 'self', 'href' => 'https://self'], ['rel' => 'up', 'href' => 'https://up'], ['rel' => 'up', 'href' => 'https://second']],
        ]);

        self::assertSame('ABC', $object->string('id'));
        self::assertNull($object->string('number'));
        self::assertSame(12, $object->int('number'));
        self::assertNull($object->int('text'));
        self::assertNull($object->int('missing'));
        self::assertSame('ABC', $object->id('id'));
        self::assertNull($object->id('bad_id'));
        self::assertNull($object->id('number'));
        self::assertSame('CHILD', $object->object('child')->string('id'));
        self::assertNull($object->object('text')->string('id'));
        self::assertSame(['ONE', 'THREE'], array_map(static fn (PayPalObject $item): ?string => $item->string('id'), $object->list('list')));
        self::assertSame([], $object->list('text'));
        self::assertSame([], $object->list('missing'));
        self::assertSame('https://up', $object->link('up'));
        self::assertNull($object->link('payer-action'));
        self::assertNull($object->object('child')->link('up'));
    }

    public function testEachEnvironmentHasItsHost(): void
    {
        self::assertSame('https://api-m.sandbox.paypal.com', PayPalEnvironment::Sandbox->base());
        self::assertSame('https://api-m.paypal.com', PayPalEnvironment::Live->base());
    }
}
