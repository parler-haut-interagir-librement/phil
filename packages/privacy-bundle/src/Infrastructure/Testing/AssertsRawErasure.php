<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Testing;

use Doctrine\DBAL\Connection;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use PHPUnit\Framework\Assert;

/**
 * For the test of an eraser on its real database: fails when a personal value of the person is still in the raw rows
 * after `erase()`, read with Doctrine DBAL past every filter and identity map. An eraser that only soft deletes a row,
 * or that redacts a column and forgets another, fails it.
 *
 * ```php
 * final class BillingEraserTest extends TestCase
 * {
 *     use AssertsRawErasure;
 *
 *     public function testTheErasureLeavesNothingOfTheCustomer(): void
 *     {
 *         // The fixture: rows of the customer, and rows of someone else that must stay.
 *         $report = self::assertErasureLeavesNoPersonalValue(
 *             $this->connection,
 *             new BillingEraser($this->connection),
 *             DataSubject::fromString('customer-1'),
 *             PersonalColumns::named('invoices', 'billing_invoice', ['name', 'address'], ['customer_id' => 'customer-1']),
 *         );
 *     }
 * }
 * ```
 *
 * The values are read in the rows of the person before the erasure, then looked for in every row of the table after it;
 * see `PersonalValues` for what counts as a survivor. A store whose report effect is `Survives` or `AwaitsExpiry` is not
 * looked at after; a store the report does not name fails. For an erasure that gives no `ErasureReport`, read the values
 * with `personalValuesBefore()`, erase, and call `assertNoPersonalValueSurvives()` without a report.
 */
trait AssertsRawErasure
{
    /**
     * Reads the personal values of the person, and fails when a store holds none: the check would prove nothing.
     */
    public static function personalValuesBefore(Connection $connection, PersonalColumns ...$stores): PersonalValues
    {
        $values = PersonalValues::before($connection, ...$stores);

        Assert::assertSame([], $values->empty(), \sprintf(
            'The rows of the person hold no personal value in: %s. Give the fixture a value in each column named, or the check proves nothing.',
            implode(', ', $values->empty()),
        ));

        return $values;
    }

    public static function assertNoPersonalValueSurvives(Connection $connection, PersonalValues $before, ?ErasureReport $report = null, string $message = ''): void
    {
        $survivors = $before->survivorsAfter($connection, $report);

        Assert::assertSame([], $survivors, '' !== $message ? $message : 'The erasure left personal values in the raw rows:'.\PHP_EOL.implode(\PHP_EOL, $survivors));
    }

    /**
     * Reads the values, erases the person, and asserts none is left; returns the report, for the test's own assertions.
     */
    public static function assertErasureLeavesNoPersonalValue(Connection $connection, PersonalDataEraser $eraser, DataSubject $subject, PersonalColumns ...$stores): ErasureReport
    {
        $before = self::personalValuesBefore($connection, ...$stores);
        $report = $eraser->erase($subject);
        self::assertNoPersonalValueSurvives($connection, $before, $report);

        return $report;
    }
}
