<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Domain\ValueObject;

use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GatewayCapabilities::class)]
#[CoversClass(SavedPaymentMethod::class)]
final class GatewayCapabilitiesTest extends TestCase
{
    public function testEachCapabilityIsHeldOnceInTheOrderOfTheEnum(): void
    {
        $capabilities = GatewayCapabilities::of(GatewayCapability::OffSessionCharge, GatewayCapability::Refund, GatewayCapability::OffSessionCharge);

        self::assertSame([GatewayCapability::Refund, GatewayCapability::OffSessionCharge], $capabilities->all());
        self::assertTrue($capabilities->has(GatewayCapability::Refund));
        self::assertFalse($capabilities->has(GatewayCapability::PartialRefund));
        self::assertSame([], GatewayCapabilities::of()->all());
    }

    public function testASavedMethodKeepsTheProcessorsReferences(): void
    {
        $saved = SavedPaymentMethod::of('card', 'cus_1', 'pm_1');

        self::assertSame(['card', 'cus_1', 'pm_1'], [$saved->method, $saved->customerReference, $saved->methodReference]);
        self::assertSame(str_repeat('a', 255), SavedPaymentMethod::of('a', str_repeat('a', 255), '~')->customerReference);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function refusedSavedMethods(): iterable
    {
        $method = '"%s" is not a payment method: up to 32 lowercase letters, digits or "_", starting with a letter.';
        $reference = 'A reference of a saved payment method is 1 to 255 visible ASCII characters.';

        yield 'a method with a capital' => ['Card', 'cus_1', 'pm_1', \sprintf($method, 'Card')];
        yield 'a method starting with a digit' => ['1card', 'cus_1', 'pm_1', \sprintf($method, '1card')];
        yield 'a method of 33 characters' => [str_repeat('a', 33), 'cus_1', 'pm_1', \sprintf($method, str_repeat('a', 33))];
        yield 'a method followed by a line' => ["card\n", 'cus_1', 'pm_1', \sprintf($method, "card\n")];
        yield 'no customer' => ['card', '', 'pm_1', $reference];
        yield 'a customer of 256 characters' => ['card', str_repeat('a', 256), 'pm_1', $reference];
        yield 'a customer with a space' => ['card', 'cus 1', 'pm_1', $reference];
        yield 'a method reference followed by a line' => ['card', 'cus_1', "pm_1\n", $reference];
        yield 'no method reference' => ['card', 'cus_1', '', $reference];
    }

    #[DataProvider('refusedSavedMethods')]
    public function testASavedMethodIsRefusedUnlessWellFormed(string $method, string $customer, string $reference, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        SavedPaymentMethod::of($method, $customer, $reference);
    }
}
