<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\Receipt;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpenseLine::class)]
#[CoversClass(Receipt::class)]
final class ExpenseLineTest extends TestCase
{
    public function testAnAmountSpent(): void
    {
        $line = ExpenseLine::spent('c-1', 2, 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('0.01'), Policies::money('0'));

        self::assertSame(['c-1', 2, 'meals', 'Lunch'], [$line->claimId, $line->position, $line->category, $line->description]);
        self::assertEquals(Policies::at('2026-03-01'), $line->incurredOn);
        self::assertSame([1, 'CAD', 0, 'CAD'], [$line->amount()->minorUnits, $line->amount()->currency->code, $line->recoverableTax()->minorUnits, $line->recoverableTax()->currency->code]);
        self::assertNotInstanceOf(Distance::class, $line->distance());
    }

    public function testADistanceDriven(): void
    {
        $line = ExpenseLine::driven('c-1', 1, 'travel', Policies::at('2026-03-01'), str_repeat('é', 255), Distance::read('12.5'), Policies::money('8.75'));

        self::assertSame([875, 0, 125], [$line->amount()->minorUnits, $line->recoverableTax()->minorUnits, $line->distance()?->tenths]);
    }

    public function testALineIsDescribed(): void
    {
        foreach (['', ' ', str_repeat('é', 256)] as $description) {
            try {
                ExpenseLine::spent('c-1', 1, 'meals', Policies::at('2026-03-01'), $description, Policies::money('1'), Policies::money('0'));
                self::fail('A line without a description of 1 to 255 characters is refused.');
            } catch (ExpenseRefused $refused) {
                self::assertSame('The description is invalid: it is 1 to 255 characters.', $refused->getMessage());
            }
        }
    }

    public function testALineIsAboveZero(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The amount is invalid: it is above zero.');

        ExpenseLine::spent('c-1', 1, 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('0'), Policies::money('0'));
    }

    public function testAReceiptKeepsItsFile(): void
    {
        $receipt = Receipt::of('r-1', 'c-1', 2, Policies::receipt(), Policies::at('2026-03-01'));

        self::assertSame(['r-1', 'c-1', 2], [$receipt->id, $receipt->claimId, $receipt->line]);
        self::assertSame(['files/receipt.pdf', 'receipt.pdf', 'application/pdf'], [$receipt->reference, $receipt->name, $receipt->mediaType]);
        self::assertEquals(Policies::receipt(), $receipt->file());
        self::assertEquals(Policies::at('2026-03-01'), $receipt->attachedAt);
    }
}
