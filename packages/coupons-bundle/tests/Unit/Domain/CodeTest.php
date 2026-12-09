<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Domain;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Code::class)]
final class CodeTest extends TestCase
{
    #[TestWith(['SPRING26', 'SPRING26'])]
    #[TestWith(['spring26', 'SPRING26'])]
    #[TestWith(['spr-ing 26', 'SPRING26'])]
    #[TestWith(["\tABCD-EFGH ", 'ABCDEFGH'])]
    #[TestWith(['ABCD', 'ABCD'])]
    #[TestWith(['ABCDEFGHIJKLMNOPQRSTUVWXYZ012345', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ012345'])]
    public function testWhatAPersonTypesIsReadLeniently(string $input, string $value): void
    {
        self::assertSame($value, Code::of($input)->value);
        self::assertSame($value, Code::tryFrom($input)?->value);
        self::assertSame($value, (string) Code::of($input));
    }

    #[TestWith([''])]
    #[TestWith(['ABC'])]
    #[TestWith(['ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456'])]
    #[TestWith(['ABC_DEF'])]
    #[TestWith(['ÉTÉ2026'])]
    #[TestWith(["ABCD\n"])]
    #[TestWith(['ABCD.EFGH'])]
    public function testATextThatCannotBeACodeIsRefused(string $input): void
    {
        self::assertNull(Code::tryFrom($input));

        $this->expectException(InvalidCoupon::class);

        Code::of($input);
    }

    public function testTheRefusalQuotesTheStartOfTheTextOnly(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"'.str_repeat('a', 64).'" is not a promo code: 4 to 32 letters and digits, spaces and hyphens aside.'));

        Code::of(str_repeat('a', 70));
    }

    public function testTheRefusalCountsCharactersNotBytes(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"'.str_repeat('é', 64).'" is not a promo code: 4 to 32 letters and digits, spaces and hyphens aside.'));

        Code::of(str_repeat('é', 70));
    }

    public function testTheRefusalNeverQuotesBrokenUtf8(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('"?" is not a promo code: 4 to 32 letters and digits, spaces and hyphens aside.'));

        Code::of("\xC3");
    }

    public function testACodeIsGroupedForReading(): void
    {
        self::assertSame('ABCD-EFGH-IJ', Code::of('ABCDEFGHIJ')->grouped());
        self::assertSame('ABC-DEF', Code::of('ABCDEF')->grouped(3));
    }

    public function testTwoCodesAreEqualByTheirValue(): void
    {
        self::assertTrue(Code::of('abcd-efgh')->equals(Code::of('ABCDEFGH')));
        self::assertFalse(Code::of('ABCDEFGH')->equals(Code::of('ABCDEFGI')));
    }
}
