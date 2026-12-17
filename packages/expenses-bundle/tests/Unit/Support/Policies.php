<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Support;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExpensesBundle\Domain\Claim\ReceiptFile;
use Phil\ExpensesBundle\Domain\Policy\Category;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Domain\Policy\MileageRate;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;

/**
 * A policy in Canadian dollars: a receipt above 25 $, a second approval above 1,000 $, 0.70 $ a kilometre, meals
 * with GST and QST recovered and travel booked to 5200 with a limit of 500 $ a line.
 */
final class Policies
{
    public const string TEXT = 'Keep your receipts.';

    public static function policy(): ExpensePolicy
    {
        return new ExpensePolicy(
            self::cad(),
            self::TEXT,
            [
                new Category('meals', 'Meals', '5100', ['GST', 'QST']),
                new Category('travel', 'Travel', '5200', [], self::money('500.00')),
                new Category('office', 'Office'),
            ],
            [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')],
            self::money('25.00'),
            self::money('1000.00'),
            MileageRate::ofDecimal('0.70', self::cad(), 'km'),
        );
    }

    public static function cad(): Currency
    {
        return Currency::of('CAD');
    }

    public static function money(string $amount): Money
    {
        return Money::ofDecimal($amount, Currency::of('CAD'));
    }

    public static function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }

    public static function receipt(string $name = 'receipt.pdf'): ReceiptFile
    {
        return new ReceiptFile('files/'.$name, $name, 'application/pdf');
    }
}
