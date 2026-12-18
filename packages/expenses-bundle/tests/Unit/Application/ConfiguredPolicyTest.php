<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Application;

use Phil\ExpensesBundle\Application\ConfiguredPolicy;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Category;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredPolicy::class)]
final class ConfiguredPolicyTest extends TestCase
{
    private const array CONFIG = [
        'currency' => 'CAD',
        'policy' => 'Keep your receipts.',
        'receipt_required_above' => '25.00',
        'second_approval_above' => '1000',
        'mileage' => ['rate' => '0.705', 'unit' => 'mi'],
        'taxes' => ['GST' => '5', 'QST' => '9.975'],
        'categories' => [
            'meals' => ['label' => 'Meals', 'account' => '5100', 'taxes' => ['GST', 'QST'], 'limit' => '80'],
            'office' => ['label' => 'Office', 'account' => null, 'taxes' => [], 'limit' => null],
        ],
    ];

    public function testThePolicyIsReadFromTheConfiguration(): void
    {
        $policy = ConfiguredPolicy::policy(self::CONFIG);

        self::assertSame(['CAD', 'Keep your receipts.', 2500, 100000], [$policy->currency->code, $policy->text, $policy->receiptAbove?->minorUnits, $policy->secondApprovalAbove?->minorUnits]);
        self::assertSame([7050, 'mi'], [$policy->mileage?->hundredthsOfMinor, $policy->mileage?->unit]);
        self::assertSame(['meals', 'office'], array_map(static fn (Category $category): string => $category->code, $policy->categories()));
        $meals = $policy->category('meals');
        self::assertSame(['Meals', '5100', ['GST', 'QST'], 8000], [$meals->label, $meals->account, $meals->taxes, $meals->limit?->minorUnits]);
        self::assertNull($policy->category('office')->limit);
        self::assertSame(131, $policy->recoverableTax($meals, Money::ofDecimal('10', $policy->currency))->minorUnits);
    }

    public function testWhatIsOptionalMayBeLeftOut(): void
    {
        $config = self::CONFIG;
        unset($config['mileage']);
        $policy = ConfiguredPolicy::policy([...$config, 'receipt_required_above' => null, 'second_approval_above' => null]);

        self::assertNull($policy->mileage);
        self::assertNull($policy->receiptAbove);
        self::assertNull($policy->secondApprovalAbove);
    }

    public function testNumericCodesAreRead(): void
    {
        $policy = ConfiguredPolicy::policy([...self::CONFIG, 'categories' => [5100 => ['label' => 'Meals', 'account' => null, 'taxes' => [], 'limit' => null]]]);

        self::assertSame('5100', $policy->categories()[0]->code);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'an unknown currency' => [['currency' => 'XYZ'], 'The expense policy is invalid: '];
        yield 'a lowercase currency' => [['currency' => 'cad'], 'The expense policy is invalid: '];
        yield 'a threshold too precise' => [['receipt_required_above' => '25.001'], 'The expense policy is invalid: '];
        yield 'a limit that is no amount' => [['categories' => ['office' => ['label' => 'Office', 'account' => null, 'taxes' => [], 'limit' => 'free']]], 'The expense policy is invalid: '];
        yield 'a tax that is no percentage' => [['taxes' => ['GST' => 'five']], 'The expense policy is invalid: '];
        yield 'a wrong category' => [['categories' => ['Office' => ['label' => 'Office', 'account' => null, 'taxes' => [], 'limit' => null]]], 'has a code'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationIsRefusedAsAWrongPolicy(array $config, string $message): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains($message);

        /** @phpstan-ignore argument.type (the configuration is wrong on purpose) */
        ConfiguredPolicy::policy([...self::CONFIG, ...$config]);
    }
}
