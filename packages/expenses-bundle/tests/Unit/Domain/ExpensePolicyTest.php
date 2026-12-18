<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Category;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Domain\Policy\MileageRate;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpensePolicy::class)]
final class ExpensePolicyTest extends TestCase
{
    public function testThePolicyKeepsTheHashOfItsText(): void
    {
        $policy = Policies::policy();

        self::assertSame(hash('sha256', Policies::TEXT), $policy->hash);
        self::assertSame(Policies::TEXT, $policy->text);
        self::assertSame('CAD', $policy->currency->code);
        self::assertSame(7000, $policy->mileage?->hundredthsOfMinor);
    }

    public function testTheCategoriesAreFoundByCode(): void
    {
        $policy = Policies::policy();

        self::assertSame(['meals', 'travel', 'office'], array_map(static fn (Category $category): string => $category->code, $policy->categories()));
        self::assertSame('Travel', $policy->category('travel')->label);
        self::assertTrue($policy->hasCategory('office'));
        self::assertFalse($policy->hasCategory('gifts'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('No expense category is known as "gifts".');

        $policy->category('gifts');
    }

    public function testAReceiptIsNeededAboveTheThreshold(): void
    {
        $policy = Policies::policy();

        self::assertFalse($policy->needsReceipt(Policies::money('25.00')));
        self::assertTrue($policy->needsReceipt(Policies::money('25.01')));
        self::assertFalse(new ExpensePolicy(Policies::cad(), 'Text', [new Category('office', 'Office')])->needsReceipt(Policies::money('1000000')));
    }

    public function testALineIsAboveTheLimitOfItsCategory(): void
    {
        $policy = Policies::policy();

        self::assertFalse($policy->isAboveLimit($policy->category('travel'), Policies::money('500.00')));
        self::assertTrue($policy->isAboveLimit($policy->category('travel'), Policies::money('500.01')));
        self::assertFalse($policy->isAboveLimit($policy->category('office'), Policies::money('1000000')));
    }

    public function testASecondApprovalIsNeededAboveTheThreshold(): void
    {
        $policy = Policies::policy();

        self::assertSame(1, $policy->requiredApprovals(Policies::money('1000.00')));
        self::assertSame(2, $policy->requiredApprovals(Policies::money('1000.01')));
        self::assertSame(1, new ExpensePolicy(Policies::cad(), 'Text', [new Category('office', 'Office')])->requiredApprovals(Policies::money('1000000')));
    }

    public function testTheRecoverableTaxesAreTakenOutOfTheAmount(): void
    {
        $policy = Policies::policy();

        // 10.00 with GST at 5 % and QST at 9.975 %: GST 0.44 and QST 0.87.
        self::assertSame(131, $policy->recoverableTax($policy->category('meals'), Policies::money('10.00'))->minorUnits);
        self::assertTrue($policy->recoverableTax($policy->category('office'), Policies::money('10.00'))->isZero());
        self::assertSame('CAD', $policy->recoverableTax($policy->category('office'), Policies::money('10.00'))->currency->code);
    }

    public function testOnlyTheNamedTaxesAreRecovered(): void
    {
        $policy = new ExpensePolicy(Policies::cad(), 'Text', [new Category('books', 'Books', null, ['GST'])], [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')]);

        self::assertSame(50, $policy->recoverableTax($policy->category('books'), Policies::money('10.50'))->minorUnits);
    }

    /**
     * @return iterable<string, array{callable(): ExpensePolicy, string}>
     */
    public static function wrongPolicies(): iterable
    {
        $office = new Category('office', 'Office');

        yield 'no text' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), " \n", [$office]), 'its text, shown to every requester, is not empty'];
        yield 'no category' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', []), 'it names at least one category'];
        yield 'two categories of one code' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', [$office, new Category('office', 'Bureau')]), 'two categories have the code "office"'];
        yield 'a limit in another currency' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', [new Category('office', 'Office', null, [], self::usd())]), 'the limit of the category "office" is in CAD'];
        yield 'a tax without a rate' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', [new Category('meals', 'Meals', null, ['GST', 'QST'])], [TaxRate::ofPercent('GST', '5')]), 'the category "meals" recovers the tax QST, which has no rate'];
        yield 'a receipt threshold in another currency' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', [$office], [], self::usd()), 'its amounts are in CAD'];
        yield 'an approval threshold in another currency' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', [$office], [], null, self::usd()), 'its amounts are in CAD'];
        yield 'a mileage rate in another currency' => [static fn (): ExpensePolicy => new ExpensePolicy(Policies::cad(), 'Text', [$office], [], null, null, MileageRate::of(70, Currency::of('USD'), 'mi')), 'its amounts are in CAD'];
    }

    /**
     * @param callable(): ExpensePolicy $policy
     */
    #[DataProvider('wrongPolicies')]
    public function testAWrongPolicyIsRefused(callable $policy, string $message): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The expense policy is invalid: '.$message.'.');

        $policy();
    }

    public function testAmountsInItsCurrencyAreAccepted(): void
    {
        $policy = new ExpensePolicy(Policies::cad(), 'Text', [new Category('office', 'Office', null, [], Policies::money('5'))], [], Policies::money('1'), Policies::money('2'), MileageRate::of(70, Policies::cad(), 'km'));

        self::assertSame(100, $policy->receiptAbove?->minorUnits);
        self::assertSame(200, $policy->secondApprovalAbove?->minorUnits);
    }

    private static function usd(): Money
    {
        return Money::ofDecimal('1', Currency::of('USD'));
    }
}
