<?php

declare(strict_types=1);

namespace Phil\Tax\Tests\Unit;

use DateTimeImmutable;
use Phil\Tax\Exception\InvalidExemption;
use Phil\Tax\Exception\InvalidTaxRate;
use Phil\Tax\Exception\TaxException;
use Phil\Tax\TaxExemption;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaxExemption::class)]
#[CoversClass(InvalidExemption::class)]
final class TaxExemptionTest extends TestCase
{
    public function testTheExemptedRatesAreDroppedWhileItHolds(): void
    {
        $exemption = $this->reseller();
        $rates = [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975'), TaxRate::ofPercent('ECO', '1')];

        $remaining = $exemption->remaining($rates, new DateTimeImmutable('2026-06-01'));

        self::assertSame(['ECO'], array_map(static fn (TaxRate $rate): string => $rate->code, $remaining));
    }

    public function testEveryRateIsDueOutsideItsPeriod(): void
    {
        $exemption = $this->reseller();
        $rates = [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')];

        self::assertSame($rates, $exemption->remaining($rates, new DateTimeImmutable('2025-12-31 23:59:59')));
        self::assertSame($rates, $exemption->remaining($rates, new DateTimeImmutable('2027-01-01')));
    }

    public function testItHoldsFromItsFirstInstantUntilJustBeforeItsEnd(): void
    {
        $exemption = $this->reseller();

        self::assertTrue($exemption->holdsOn(new DateTimeImmutable('2026-01-01')));
        self::assertTrue($exemption->holdsOn(new DateTimeImmutable('2026-12-31 23:59:59')));
        self::assertFalse($exemption->holdsOn(new DateTimeImmutable('2027-01-01')));
        self::assertFalse($exemption->holdsOn(new DateTimeImmutable('2025-12-31 23:59:59')));
    }

    public function testAProofWithoutEndHoldsFromItsStart(): void
    {
        $exemption = TaxExemption::verified('123456789RT0001', ['GST'], new DateTimeImmutable('2026-01-02'), new DateTimeImmutable('2026-01-01'));

        self::assertTrue($exemption->holdsOn(new DateTimeImmutable('2099-01-01')));
        self::assertFalse($exemption->holdsOn(new DateTimeImmutable('2025-12-31')));
        self::assertNull($exemption->validUntil);
    }

    public function testItHoldsForTheVerifiedNumberOnly(): void
    {
        $exemption = $this->reseller();

        self::assertSame('1234567890TQ0001', $exemption->number);
        self::assertTrue($exemption->isFor('1234567890tq0001'));
        self::assertTrue($exemption->isFor(" 1234567890 TQ\t0001 "));
        self::assertFalse($exemption->isFor('1234567890TQ0002'));
    }

    public function testItKeepsWhatWasVerified(): void
    {
        $exemption = TaxExemption::verified('A-1', ['GST', 'GST', 'QST'], new DateTimeImmutable('2026-01-02'), new DateTimeImmutable('2026-01-01'));

        self::assertSame(['GST', 'QST'], $exemption->codes);
        self::assertEquals(new DateTimeImmutable('2026-01-02'), $exemption->verifiedAt);
        self::assertEquals(new DateTimeImmutable('2026-01-01'), $exemption->validFrom);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function numbers(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces only' => ['   '];
        yield 'punctuation' => ['123/456'];
        yield 'too long' => [str_repeat('A', 65)];
    }

    #[DataProvider('numbers')]
    public function testANumberNoProofBearsIsRefused(string $number): void
    {
        $this->expectException(InvalidExemption::class);
        $this->expectExceptionMessageIsOrContains('is not the number of a proof');

        TaxExemption::verified($number, ['GST'], new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01'));
    }

    public function testTheLongestNumberIsKept(): void
    {
        $number = str_repeat('A', 64);

        self::assertSame($number, TaxExemption::verified($number, ['GST'], new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01'))->number);
    }

    public function testAnExemptionLiftsATax(): void
    {
        $this->expectException(InvalidExemption::class);
        $this->expectExceptionMessageIsOrContains('at least one tax');

        TaxExemption::verified('A1', [], new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codes(): iterable
    {
        yield 'lowercase' => ['qst'];
        yield 'trailing newline' => ["QST\n"];
        yield 'leading junk' => ['1QST'];
        yield 'trailing junk' => ['QST!'];
    }

    #[DataProvider('codes')]
    public function testACodeNoRateBearsIsRefused(string $code): void
    {
        $this->expectException(InvalidTaxRate::class);

        TaxExemption::verified('A1', ['GST', $code], new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01'));
    }

    public function testAPeriodEndingWhenItBeginsIsRefused(): void
    {
        $this->expectException(TaxException::class);
        $this->expectExceptionMessageIsOrContains('ends after it begins');

        TaxExemption::verified('A1', ['GST'], new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-01'));
    }

    private function reseller(): TaxExemption
    {
        return TaxExemption::verified('1234567890 TQ 0001', ['GST', 'QST'], new DateTimeImmutable('2025-12-15'), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2027-01-01'));
    }
}
