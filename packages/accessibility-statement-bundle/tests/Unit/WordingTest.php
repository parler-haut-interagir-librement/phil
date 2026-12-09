<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Tests\Unit;

use Phil\AccessibilityCheck\ConformanceLevel;
use Phil\AccessibilityStatement\ConformanceTarget;
use Phil\AccessibilityStatement\Framework;
use Phil\AccessibilityStatement\Standard;
use Phil\AccessibilityStatementBundle\Domain\Wording;
use Phil\AccessibilityStatementBundle\PhilAccessibilityStatementBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Wording::class)]
final class WordingTest extends TestCase
{
    public function testEveryWordingOfTheConfigurationIsKnown(): void
    {
        self::assertSame(PhilAccessibilityStatementBundle::WORDINGS, array_column(Wording::cases(), 'value'));
    }

    public function testEachWordingSpeaksOfItsStandardsTheOneThatBindsTodayFirst(): void
    {
        self::assertSame([
            'wcag' => [],
            'en-301-549' => [Framework::En301549V321, Framework::En301549V411],
            'aca' => [Framework::CanAscEn301549],
            'sgqri-008' => [Framework::Sgqri008],
        ], array_combine(array_column(Wording::cases(), 'value'), array_map(static fn (Wording $wording): array => $wording->frameworks(), Wording::cases())));
    }

    public function testAStatementWithoutAStandardIsReadUnderTheOneThatBindsToday(): void
    {
        $target = new ConformanceTarget();

        self::assertNull(Wording::Wcag->framework($target));
        self::assertSame(Framework::En301549V321, Wording::En301549->framework($target));
        self::assertSame(Framework::CanAscEn301549, Wording::Aca->framework($target));
        self::assertSame(Framework::Sgqri008, Wording::Sgqri008->framework($target));
    }

    public function testTheStatementsOwnStandardIsNamedWhenTheWordingSpeaksOfIt(): void
    {
        $edition2026 = new ConformanceTarget(Standard::Wcag22, ConformanceLevel::AA, Framework::En301549V411);

        self::assertSame(Framework::En301549V411, Wording::En301549->framework($edition2026));
        self::assertSame(Framework::En301549V411, Wording::Wcag->framework($edition2026));
        self::assertSame(Framework::CanAscEn301549, Wording::Aca->framework($edition2026), 'the wording names its own standard, never another');
        self::assertNull(Wording::En301549->refusal($edition2026));
        self::assertNull(Wording::Wcag->refusal($edition2026));
        self::assertNull(Wording::Aca->refusal(new ConformanceTarget(Standard::Wcag21)));
        self::assertNull(Wording::Wcag->refusal(new ConformanceTarget(Standard::Wcag20, ConformanceLevel::A)));
    }

    #[DataProvider('refusals')]
    public function testATargetThatDoesNotGoWithTheWordingIsRefusedWithItsReason(Wording $wording, ConformanceTarget $target, string $reason): void
    {
        self::assertSame($reason, $wording->refusal($target));
    }

    /**
     * @return iterable<string, array{Wording, ConformanceTarget, string}>
     */
    public static function refusals(): iterable
    {
        yield 'another standard' => [Wording::En301549, new ConformanceTarget(framework: Framework::Sgqri008), 'The wording "en-301-549" speaks of EN 301 549 V3.2.1 or EN 301 549 V4.1.1, not of SGQRI 008 3.0.'];
        yield 'a version older than the default standard' => [Wording::Aca, new ConformanceTarget(Standard::Wcag20), 'CAN/ASC-EN 301 549:2024 requires WCAG 2.1 AA or more; the statement claims WCAG 2.0 AA.'];
        yield 'a level lower than the default standard' => [Wording::Sgqri008, new ConformanceTarget(level: ConformanceLevel::A), 'SGQRI 008 3.0 requires WCAG 2.1 AA or more; the statement claims WCAG 2.2 A.'];
    }
}
