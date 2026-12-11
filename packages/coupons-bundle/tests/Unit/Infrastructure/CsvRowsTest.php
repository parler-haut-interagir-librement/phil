<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Infrastructure\Csv\CsvRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(CsvRows::class)]
final class CsvRowsTest extends TestCase
{
    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'coupons');
        $this->path = false === $path ? self::fail('No temporary file.') : $path;
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testTheRowsAreReadByColumn(): void
    {
        file_put_contents($this->path, "\u{FEFF} Code ,Max_Uses,label\r\nABCD2345,3,\"Partner, A\"\r\n\r\nEFGH2345,,\"Café \"\"B\"\"\"\r\n");

        self::assertSame([
            2 => ['code' => 'ABCD2345', 'max_uses' => '3', 'label' => 'Partner, A'],
            4 => ['code' => 'EFGH2345', 'max_uses' => '', 'label' => 'Café "B"'],
        ], CsvRows::read($this->path));
    }

    #[TestWith([';'])]
    #[TestWith(["\t"])]
    public function testTheOtherSeparators(string $delimiter): void
    {
        file_put_contents($this->path, \sprintf("code%1\$slabel\nABCD2345%1\$sA,B\n", $delimiter));

        self::assertSame([2 => ['code' => 'ABCD2345', 'label' => 'A,B']], CsvRows::read($this->path, $delimiter));
    }

    public function testABackslashEscapesNothing(): void
    {
        file_put_contents($this->path, "code,label\nABCD2345,\"A\\\"\n");

        self::assertSame([2 => ['code' => 'ABCD2345', 'label' => 'A\\']], CsvRows::read($this->path));
    }

    public function testTheLastRowNeedsNoLineFeed(): void
    {
        file_put_contents($this->path, "code\nABCD2345");

        self::assertSame([2 => ['code' => 'ABCD2345']], CsvRows::read($this->path));
    }

    public function testABlankRowAndAnEmptyQuotedCellAreSkipped(): void
    {
        file_put_contents($this->path, "code\n\n\"\"\nABCD2345\n");

        self::assertSame([4 => ['code' => 'ABCD2345']], CsvRows::read($this->path));
    }

    public function testAHeaderAloneHoldsNoRow(): void
    {
        file_put_contents($this->path, "code\n");

        self::assertSame([], CsvRows::read($this->path));
    }

    #[TestWith(['', 'The file holds no row.'])]
    #[TestWith(["\u{FEFF}", 'The file holds no row.'])]
    #[TestWith(['co', 'The first row names the columns, each once, and one of them is "code".'])]
    #[TestWith(["\n\n", 'The file holds no row.'])]
    #[TestWith(["label\nA\n", 'The first row names the columns, each once, and one of them is "code".'])]
    #[TestWith(["code,Code\nA,B\n", 'The first row names the columns, each once, and one of them is "code".'])]
    #[TestWith(["code,label\nA\n", 'Row 2 holds 1 cells, the first row 2.'])]
    #[TestWith(["code\nA,B\n", 'Row 2 holds 2 cells, the first row 1.'])]
    #[TestWith(["code\n\xff\n", 'Row 2 is not written in UTF-8.'])]
    #[TestWith(["\xffcode\n", 'Row 1 is not written in UTF-8.'])]
    public function testAFileThatIsNotSuchATableIsRefused(string $content, string $reason): void
    {
        file_put_contents($this->path, $content);

        $this->expectExceptionObject(InvalidCoupon::because($reason));

        CsvRows::read($this->path);
    }

    public function testAFileThatCannotBeReadIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The file /nowhere/codes.csv cannot be read.'));

        CsvRows::read('/nowhere/codes.csv');
    }

    #[TestWith(['|'])]
    #[TestWith([''])]
    #[TestWith([',,'])]
    public function testAnotherSeparatorIsRefused(string $delimiter): void
    {
        file_put_contents($this->path, "code\nA\n");

        $this->expectExceptionObject(InvalidCoupon::because('The columns are separated by a comma, a semicolon or a tab.'));

        CsvRows::read($this->path, $delimiter);
    }
}
