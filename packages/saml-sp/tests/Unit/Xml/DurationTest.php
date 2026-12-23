<?php

declare(strict_types=1);

namespace Phil\SamlSp\Tests\Unit\Xml;

use Phil\SamlSp\Exception\InvalidMessage;
use Phil\SamlSp\Xml\Duration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Duration::class)]
final class DurationTest extends TestCase
{
    /**
     * @return iterable<array{string, int}>
     */
    public static function durations(): iterable
    {
        yield ['P1Y', 31_536_000];
        yield ['P1M', 2_419_200];
        yield ['P7D', 604_800];
        yield ['PT6H', 21_600];
        yield ['PT5M', 300];
        yield ['PT604800S', 604_800];
        yield ['PT1.9S', 1];
        yield ['P1Y2M3DT4H5M6S', 31_536_000 + 2 * 2_419_200 + 3 * 86_400 + 4 * 3_600 + 5 * 60 + 6];
    }

    #[DataProvider('durations')]
    public function testADurationIsReadInSeconds(string $text, int $seconds): void
    {
        self::assertSame($seconds, Duration::seconds($text, 'The duration'));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function refused(): iterable
    {
        foreach (['', 'P', 'PT', 'P1DT', '-P1D', 'P1H', 'PT1D', 'P1.5D', 'PT.5S', 'P1D ', ' P1D', "P1D\n", 'P1234567890D', '86400'] as $text) {
            yield [$text];
        }
    }

    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $text): void
    {
        $this->expectException(InvalidMessage::class);
        $this->expectExceptionMessageIsOrContains('The duration is not a duration.');

        Duration::seconds($text, 'The duration');
    }
}
