<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DonationLine::class)]
final class DonationLineTest extends TestCase
{
    use AssertsRefusal;

    public function testAOneTimeLine(): void
    {
        $line = DonationLine::of('general', Frequency::OneTime);

        self::assertSame('general', $line->fund);
        self::assertSame(Frequency::OneTime, $line->frequency);
        self::assertNull($line->pledge);
        self::assertSame('general:one_time', $line->id());
    }

    public function testAMonthlyLine(): void
    {
        self::assertSame('general:monthly', DonationLine::of('general', Frequency::Monthly)->id());
    }

    public function testTheLineOfALaterCharge(): void
    {
        $pledge = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(2_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-12-01T10:00:00Z'));
        $line = DonationLine::renewal($pledge);

        self::assertSame(Frequency::Monthly, $line->frequency);
        self::assertSame($pledge->id, $line->pledge);
        self::assertSame('general:monthly:'.$pledge->id, $line->id());
        self::assertEquals($line, DonationLine::parse($line->id()));
    }

    public function testAFundThatIsNoneIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => DonationLine::of('a:monthly', Frequency::OneTime), '"a:monthly" is not a fund identifier.');
    }

    #[DataProvider('read')]
    public function testRead(string $id): void
    {
        self::assertSame($id, DonationLine::parse($id)?->id());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function read(): iterable
    {
        yield 'one time' => ['general:one_time'];
        yield 'monthly' => ['spring-drive_2:monthly'];
        yield 'a charge' => ['general:monthly:p0123456789abcdef01234567'];
    }

    #[DataProvider('refused')]
    public function testRefused(string $id): void
    {
        self::assertNull(DonationLine::parse($id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'a fund alone' => ['general'];
        yield 'a fund with capitals' => ['General:one_time'];
        yield 'an unknown frequency' => ['general:weekly'];
        yield 'four parts' => ['general:monthly:p0123456789abcdef01234567:x'];
        yield 'a one-time charge' => ['general:one_time:p0123456789abcdef01234567'];
        yield 'a pledge that is none' => ['general:monthly:p0123'];
        yield 'an empty pledge' => ['general:monthly:'];
    }
}
