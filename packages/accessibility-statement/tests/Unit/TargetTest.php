<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatement\Tests\Unit;

use Phil\AccessibilityCheck\ConformanceLevel;
use Phil\AccessibilityCheck\SuccessCriterion;
use Phil\AccessibilityStatement\ConformanceStatus;
use Phil\AccessibilityStatement\ConformanceTarget;
use Phil\AccessibilityStatement\Exception\InvalidStatement;
use Phil\AccessibilityStatement\Framework;
use Phil\AccessibilityStatement\NonConformity;
use Phil\AccessibilityStatement\NonConformityReason;
use Phil\AccessibilityStatement\Standard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Standard::class)]
#[CoversClass(ConformanceTarget::class)]
#[CoversClass(Framework::class)]
#[CoversClass(ConformanceStatus::class)]
#[CoversClass(NonConformityReason::class)]
final class TargetTest extends TestCase
{
    public function testEachVersionOfWcagHasItsTitleAndRecommendation(): void
    {
        self::assertSame(['WCAG 2.0', 'WCAG 2.1', 'WCAG 2.2'], array_map(static fn (Standard $standard): string => $standard->title(), Standard::cases()));
        self::assertSame(
            ['https://www.w3.org/TR/WCAG20/', 'https://www.w3.org/TR/WCAG21/', 'https://www.w3.org/TR/WCAG22/'],
            array_map(static fn (Standard $standard): string => $standard->url(), Standard::cases()),
        );
    }

    public function testEachVersionIncludesTheCriteriaItDefines(): void
    {
        self::assertTrue(Standard::Wcag22->includes(SuccessCriterion::TargetSizeMinimum));
        self::assertFalse(Standard::Wcag21->includes(SuccessCriterion::TargetSizeMinimum));
        self::assertTrue(Standard::Wcag21->includes(SuccessCriterion::Reflow));
        self::assertFalse(Standard::Wcag20->includes(SuccessCriterion::Reflow));
        self::assertFalse(Standard::Wcag20->includes(SuccessCriterion::ConsistentHelp));
        self::assertTrue(Standard::Wcag20->includes(SuccessCriterion::ContrastMinimum));
        self::assertTrue(Standard::Wcag21->includes(SuccessCriterion::ContrastMinimum));
    }

    public function testATargetCoversTheCriteriaOfItsVersionUpToItsLevel(): void
    {
        $counts = [];

        foreach (Standard::cases() as $standard) {
            foreach (ConformanceLevel::cases() as $level) {
                $counts[$standard->title().' '.$level->value] = \count(new ConformanceTarget($standard, $level)->criteria());
            }
        }

        // The numbers of criteria the W3C gives: 4.1.1 Parsing, gone from WCAG 2.2, is counted in neither.
        self::assertSame([
            'WCAG 2.0 A' => 24, 'WCAG 2.0 AA' => 37, 'WCAG 2.0 AAA' => 60,
            'WCAG 2.1 A' => 29, 'WCAG 2.1 AA' => 49, 'WCAG 2.1 AAA' => 77,
            'WCAG 2.2 A' => 31, 'WCAG 2.2 AA' => 55, 'WCAG 2.2 AAA' => 86,
        ], $counts);

        self::assertSame(range(0, 36), array_keys(new ConformanceTarget(Standard::Wcag20)->criteria()));

        $target = new ConformanceTarget();
        self::assertSame('WCAG 2.2 AA', $target->describe());
        self::assertSame(SuccessCriterion::NonTextContent, $target->criteria()[0]);
        self::assertTrue($target->covers(SuccessCriterion::ContrastMinimum));
        self::assertFalse($target->covers(SuccessCriterion::ContrastEnhanced));
        self::assertFalse(new ConformanceTarget(level: ConformanceLevel::A)->covers(SuccessCriterion::ContrastMinimum));
        self::assertSame('WCAG 2.1 AAA', new ConformanceTarget(Standard::Wcag21, ConformanceLevel::AAA)->describe());
    }

    public function testTheStatusFollowsTheShareOfCriteriaNotMet(): void
    {
        $target = new ConformanceTarget(Standard::Wcag20, ConformanceLevel::A);
        $criteria = $target->criteria();
        $failing = static fn (int $count): array => array_map(static fn (SuccessCriterion $criterion): NonConformity => new NonConformity($criterion), \array_slice($criteria, 0, $count));

        self::assertSame(ConformanceStatus::Full, ConformanceStatus::derive($target, []));
        self::assertSame(ConformanceStatus::Full, ConformanceStatus::derive($target, [new NonConformity(SuccessCriterion::NonTextContent, NonConformityReason::OutOfScope)]));
        self::assertSame(ConformanceStatus::Partial, ConformanceStatus::derive($target, $failing(1)));
        self::assertSame(ConformanceStatus::Partial, ConformanceStatus::derive($target, [...$failing(1), ...$failing(1)]));
        self::assertSame(ConformanceStatus::Partial, ConformanceStatus::derive($target, $failing(12)));
        self::assertSame(ConformanceStatus::NonConformant, ConformanceStatus::derive($target, $failing(13)));
    }

    public function testOnlyContentOutsideTheScopeLeavesConformanceWhole(): void
    {
        self::assertTrue(NonConformityReason::NonCompliance->countsAgainstConformance());
        self::assertTrue(NonConformityReason::DisproportionateBurden->countsAgainstConformance());
        self::assertFalse(NonConformityReason::OutOfScope->countsAgainstConformance());
    }

    public function testLaterVersionsAreAtLeastTheEarlierOnes(): void
    {
        self::assertTrue(Standard::Wcag22->isAtLeast(Standard::Wcag21));
        self::assertTrue(Standard::Wcag21->isAtLeast(Standard::Wcag21));
        self::assertFalse(Standard::Wcag20->isAtLeast(Standard::Wcag21));
        self::assertFalse(Standard::Wcag21->isAtLeast(Standard::Wcag22));
    }

    public function testATargetMeetsAnotherWhenNeitherItsVersionNorItsLevelIsLower(): void
    {
        $floor = new ConformanceTarget(Standard::Wcag21, ConformanceLevel::AA);

        self::assertTrue($floor->meets($floor));
        self::assertTrue(new ConformanceTarget(Standard::Wcag22, ConformanceLevel::AAA)->meets($floor));
        self::assertFalse(new ConformanceTarget(Standard::Wcag22, ConformanceLevel::A)->meets($floor));
        self::assertFalse(new ConformanceTarget(Standard::Wcag20, ConformanceLevel::AAA)->meets($floor));
    }

    public function testEachStandardHasItsEditionPageAndRequiredTarget(): void
    {
        self::assertSame(
            ['EN 301 549 V3.2.1' => 'WCAG 2.1 AA', 'EN 301 549 V4.1.1' => 'WCAG 2.2 AA', 'CAN/ASC-EN 301 549:2024' => 'WCAG 2.1 AA', 'SGQRI 008 3.0' => 'WCAG 2.1 AA'],
            array_combine(
                array_map(static fn (Framework $framework): string => $framework->title(), Framework::cases()),
                array_map(static fn (Framework $framework): string => $framework->requiredTarget()->describe(), Framework::cases()),
            ),
        );
        self::assertSame([
            'https://www.etsi.org/deliver/etsi_en/301500_301599/301549/03.02.01_60/en_301549v030201p.pdf',
            'https://www.etsi.org/deliver/etsi_en/301500_301599/301549/04.01.01_60/en_301549v040101p.pdf',
            'https://accessible.canada.ca/standards-and-technical-guides/standards-and-technical-guides-database/can-asc-en-301-5492024-accessibility-requirements-ict-products-and-services-en-301-5492021-idt',
            'https://www.quebec.ca/gouvernement/ministeres-organismes/cybersecurite-numerique/publications/standard-accessibilite-sites-web',
        ], array_map(static fn (Framework $framework): string => $framework->url(), Framework::cases()));
        self::assertSame(['en', 'en', 'en', 'fr'], array_map(static fn (Framework $framework): string => $framework->language(), Framework::cases()));
    }

    public function testTheCanadianStandardIsLinkedInFrenchForAFrenchLocale(): void
    {
        $french = 'https://accessibilite.canada.ca/normes-et-guides-techniques/base-de-donnees-des-normes-et-des-guides-techniques/can-asc-en-301-5492024-exigences-daccessibilite-pour-les-produits-et-services-de-tic-en-301-5492021-idt';

        foreach (['fr', 'FR', 'fr_CA', 'fr-CA'] as $locale) {
            self::assertSame($french, Framework::CanAscEn301549->url($locale), $locale);
            self::assertSame('fr', Framework::CanAscEn301549->language($locale), $locale);
        }

        foreach (['en', 'en_CA', 'frc', 'de-FR', ''] as $locale) {
            self::assertSame(Framework::CanAscEn301549->url(), Framework::CanAscEn301549->url($locale), $locale);
            self::assertSame('en', Framework::CanAscEn301549->language($locale), $locale);
        }

        self::assertSame(['en', 'en', 'fr'], [Framework::En301549V321->language('fr'), Framework::En301549V411->language('fr'), Framework::Sgqri008->language('en')]);
        self::assertSame(Framework::En301549V321->url(), Framework::En301549V321->url('fr'), 'ETSI publishes the standard in English only');
    }

    public function testATargetAtLeastAsStrongAsItsStandardIsKept(): void
    {
        self::assertSame(Framework::CanAscEn301549, new ConformanceTarget(Standard::Wcag21, ConformanceLevel::AA, Framework::CanAscEn301549)->framework);
        self::assertSame('WCAG 2.2 AAA', new ConformanceTarget(Standard::Wcag22, ConformanceLevel::AAA, Framework::En301549V411)->describe());
        self::assertNull(new ConformanceTarget(Standard::Wcag20, ConformanceLevel::A)->framework);
    }

    #[DataProvider('weakTargets')]
    public function testATargetWeakerThanItsStandardIsRefused(Standard $standard, ConformanceLevel $level, Framework $framework, string $message): void
    {
        try {
            new ConformanceTarget($standard, $level, $framework);
            self::fail('The target was accepted.');
        } catch (InvalidStatement $invalidStatement) {
            self::assertSame('framework_target', $invalidStatement->reason);
            self::assertSame($message, $invalidStatement->getMessage());
        }
    }

    /**
     * @return iterable<string, array{Standard, ConformanceLevel, Framework, string}>
     */
    public static function weakTargets(): iterable
    {
        yield 'an older version' => [Standard::Wcag20, ConformanceLevel::AA, Framework::En301549V321, 'EN 301 549 V3.2.1 requires WCAG 2.1 AA or more; got WCAG 2.0 AA.'];
        yield 'a lower level' => [Standard::Wcag22, ConformanceLevel::A, Framework::Sgqri008, 'SGQRI 008 3.0 requires WCAG 2.1 AA or more; got WCAG 2.2 A.'];
        yield 'the 2021 edition for the 2026 one' => [Standard::Wcag21, ConformanceLevel::AA, Framework::En301549V411, 'EN 301 549 V4.1.1 requires WCAG 2.2 AA or more; got WCAG 2.1 AA.'];
        yield 'the Canadian standard' => [Standard::Wcag20, ConformanceLevel::AAA, Framework::CanAscEn301549, 'CAN/ASC-EN 301 549:2024 requires WCAG 2.1 AA or more; got WCAG 2.0 AAA.'];
    }
}
