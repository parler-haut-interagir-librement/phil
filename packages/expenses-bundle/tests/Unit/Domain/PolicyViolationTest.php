<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\PolicyViolation;
use Phil\ExpensesBundle\Domain\Policy\ViolationKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PolicyViolation::class)]
#[CoversClass(ExpenseRefused::class)]
final class PolicyViolationTest extends TestCase
{
    public function testEachViolationIsDescribed(): void
    {
        self::assertSame(
            ['it has no line', 'the category of line 2 is not in the policy', 'line 3 needs a receipt', 'line 4 is above the limit of its category', 'the invoice is not attached'],
            [
                new PolicyViolation(ViolationKind::NoLines)->describe(),
                new PolicyViolation(ViolationKind::UnknownCategory, 2)->describe(),
                new PolicyViolation(ViolationKind::MissingReceipt, 3)->describe(),
                new PolicyViolation(ViolationKind::AboveLimit, 4)->describe(),
                new PolicyViolation(ViolationKind::NoInvoice)->describe(),
            ],
        );
    }

    public function testARefusalOfThePolicyHoldsEveryViolation(): void
    {
        $violations = [new PolicyViolation(ViolationKind::NoInvoice), new PolicyViolation(ViolationKind::MissingReceipt, 1)];
        $refused = ExpenseRefused::policyBroken('c-1', $violations);

        self::assertSame('The expense claim c-1 breaks the policy: the invoice is not attached; line 1 needs a receipt.', $refused->getMessage());
        self::assertSame($violations, $refused->violations());
        self::assertSame([], ExpenseRefused::unknown('c-1')->violations());
    }
}
