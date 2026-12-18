<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Claim\Subtotal;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Subtotal::class)]
final class SubtotalTest extends TestCase
{
    public function testNumericCodesStayStringsInTheOrderOfTheirText(): void
    {
        $subtotals = Subtotal::of(['9' => Policies::money('1'), 'b' => Policies::money('2'), '10' => Policies::money('3'), '' => Policies::money('4')]);

        self::assertSame([['', 400], ['10', 300], ['9', 100], ['b', 200]], array_map(static fn (Subtotal $subtotal): array => [$subtotal->code, $subtotal->amount->minorUnits], $subtotals));
        self::assertSame([], Subtotal::of([]));
    }
}
