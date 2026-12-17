<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Application;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Category;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Domain\Policy\MileageRate;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Phil\Tax\Exception\TaxException;
use Phil\Tax\TaxRate;

/**
 * The policy of the bundle's configuration, `phil_expenses`, read once when the container is built, so that a wrong
 * policy fails there, then for the service.
 *
 * @phpstan-type CategoryConfig array{label: string, account: string|null, taxes: list<string>, limit: string|null}
 * @phpstan-type PolicyConfig array{currency: string, policy: string, receipt_required_above: string|null, second_approval_above: string|null, mileage?: array{rate: string, unit: string}, taxes: array<array-key, string>, categories: array<array-key, CategoryConfig>}
 */
final class ConfiguredPolicy
{
    /**
     * @param PolicyConfig $config
     */
    public static function policy(array $config): ExpensePolicy
    {
        try {
            $currency = Currency::of($config['currency']);
            $categories = [];

            foreach ($config['categories'] as $code => $category) {
                $categories[] = new Category((string) $code, $category['label'], $category['account'], $category['taxes'], self::amount($category['limit'], $currency));
            }

            $taxes = [];

            foreach ($config['taxes'] as $code => $percent) {
                $taxes[] = TaxRate::ofPercent((string) $code, $percent);
            }

            $mileage = isset($config['mileage']) ? MileageRate::ofDecimal($config['mileage']['rate'], $currency, $config['mileage']['unit']) : null;

            return new ExpensePolicy($currency, $config['policy'], $categories, $taxes, self::amount($config['receipt_required_above'], $currency), self::amount($config['second_approval_above'], $currency), $mileage);
        } catch (MoneyException|TaxException $invalid) {
            throw ExpenseRefused::invalidPolicy($invalid->getMessage());
        }
    }

    private static function amount(?string $decimal, Currency $currency): ?Money
    {
        return null === $decimal ? null : Money::ofDecimal($decimal, $currency);
    }
}
