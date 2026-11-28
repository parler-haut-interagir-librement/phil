<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use DateTimeImmutable;
use Phil\Competencies\AggregationRule;
use Phil\Competencies\Competency;
use Phil\Competencies\Exception\UnknownCompetency;
use Phil\Competencies\Framework;
use Phil\Competencies\Proficiencies;
use Phil\Competencies\Proficiency;
use Phil\Competencies\ProficiencyCalculator;
use Phil\Competencies\ProficiencySource;
use Phil\Competencies\Rating;
use Phil\Competencies\Scale;
use Phil\Competencies\ScaleLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProficiencyCalculator::class)]
#[CoversClass(Proficiencies::class)]
#[CoversClass(Proficiency::class)]
final class ProficiencyCalculatorTest extends TestCase
{
    public static function scale(): Scale
    {
        return new Scale('four', [
            new ScaleLevel('novice', 'Novice'),
            new ScaleLevel('beginner', 'Beginner'),
            new ScaleLevel('competent', 'Competent', true),
            new ScaleLevel('expert', 'Expert', true),
        ]);
    }

    /**
     * all: root ← (a: at-least 2 ← a1, a2, a3), (b: manual ← b1), c.
     */
    public static function framework(): Framework
    {
        return new Framework('fw', 'Skills', self::scale(), [
            new Competency('root', 'Root'),
            new Competency('a', 'A', 'root', rule: AggregationRule::atLeast(2)),
            new Competency('a1', 'A1', 'a'),
            new Competency('a2', 'A2', 'a'),
            new Competency('a3', 'A3', 'a'),
            new Competency('b', 'B', 'root', rule: AggregationRule::manual()),
            new Competency('b1', 'B1', 'b'),
            new Competency('c', 'C', 'root'),
        ]);
    }

    private static function rating(string $competency, string $level, string $day = '10'): Rating
    {
        return new Rating($competency, $level, new DateTimeImmutable('2026-11-'.$day.'T12:00:00+00:00'));
    }

    public function testNothingRatedIsNothingProficient(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), []);

        self::assertSame('fw', $proficiencies->frameworkId);
        self::assertCount(8, $proficiencies);
        self::assertSame([], $proficiencies->proficient());
        self::assertSame([], $proficiencies->ignored);
        self::assertSame(['root', 'a', 'a1', 'a2', 'a3', 'b', 'b1', 'c'], array_map(static fn (Proficiency $proficiency): string => $proficiency->competencyId, $proficiencies->all()));

        $root = $proficiencies->of('root');
        self::assertNull($root->level);
        self::assertFalse($root->proficient);
        self::assertSame(ProficiencySource::None, $root->source);
        self::assertNull($root->rating);
        self::assertSame(0, $root->proficientChildren);
        self::assertSame(3, $root->children);
    }

    public function testChildrenMeetingTheRuleMakeTheParentProficientAtTheFirstProficientLevel(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [
            self::rating('a1', 'expert'),
            self::rating('a2', 'competent'),
            self::rating('a3', 'beginner'),
        ]);

        $a = $proficiencies->of('a');
        self::assertTrue($a->proficient);
        self::assertSame('competent', $a->level);
        self::assertSame(ProficiencySource::Aggregated, $a->source);
        self::assertNull($a->rating);
        self::assertSame(2, $a->proficientChildren);
        self::assertSame(3, $a->children);

        $a3 = $proficiencies->of('a3');
        self::assertFalse($a3->proficient);
        self::assertSame('beginner', $a3->level);
        self::assertSame(ProficiencySource::Rated, $a3->source);

        self::assertSame('expert', $proficiencies->of('a1')->level);
        self::assertSame(['a', 'a1', 'a2'], array_map(static fn (Proficiency $proficiency): string => $proficiency->competencyId, $proficiencies->proficient()));
        self::assertFalse($proficiencies->isProficient('root'));
        self::assertSame(1, $proficiencies->of('root')->proficientChildren);
    }

    public function testOneProficientChildDoesNotMeetAtLeastTwo(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [self::rating('a1', 'expert'), self::rating('a2', 'beginner')]);

        self::assertFalse($proficiencies->isProficient('a'));
        self::assertSame(ProficiencySource::None, $proficiencies->of('a')->source);
    }

    public function testAggregationClimbsTheWholeTree(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [
            self::rating('a1', 'competent'),
            self::rating('a3', 'competent'),
            self::rating('b', 'expert'),
            self::rating('c', 'competent'),
        ]);

        $root = $proficiencies->of('root');
        self::assertTrue($root->proficient);
        self::assertSame(ProficiencySource::Aggregated, $root->source);
        self::assertSame(3, $root->proficientChildren);
        self::assertSame('expert', $proficiencies->of('b')->level);
        self::assertSame(ProficiencySource::Rated, $proficiencies->of('b')->source);
    }

    public function testAManualRuleIsNeverMetByChildren(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [self::rating('b1', 'expert')]);

        self::assertFalse($proficiencies->isProficient('b'));
        self::assertSame(1, $proficiencies->of('b')->proficientChildren);
    }

    public function testAggregationLiftsARatingBelowProficiency(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [
            self::rating('a', 'novice'),
            self::rating('a1', 'competent'),
            self::rating('a2', 'competent'),
        ]);

        $a = $proficiencies->of('a');
        self::assertTrue($a->proficient);
        self::assertSame('competent', $a->level);
        self::assertSame(ProficiencySource::Aggregated, $a->source);
        self::assertSame('novice', $a->rating?->level);
    }

    public function testAProficientRatingWinsOverAggregation(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [
            self::rating('a', 'expert'),
            self::rating('a1', 'competent'),
            self::rating('a2', 'competent'),
        ]);

        self::assertSame('expert', $proficiencies->of('a')->level);
        self::assertSame(ProficiencySource::Rated, $proficiencies->of('a')->source);
    }

    public function testTheLatestRatingCounts(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [
            self::rating('c', 'competent', '12'),
            self::rating('c', 'expert', '11'),
            self::rating('c', 'novice', '13'),
            self::rating('c', 'beginner', '10'),
        ]);

        self::assertSame('novice', $proficiencies->of('c')->level);
        self::assertSame('13', $proficiencies->of('c')->rating?->ratedAt->format('d'));
        self::assertFalse($proficiencies->isProficient('c'));
    }

    public function testOfTwoRatingsAtTheSameInstantTheLaterInTheListCounts(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), [self::rating('c', 'beginner'), self::rating('c', 'expert')]);

        self::assertSame('expert', $proficiencies->of('c')->level);
    }

    public function testRatingsOutsideTheFrameworkOrItsScaleAreSetAside(): void
    {
        $elsewhere = self::rating('zz', 'expert');
        $offScale = self::rating('c', 'master');

        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), (static function () use ($elsewhere, $offScale): iterable {
            yield $elsewhere;
            yield self::rating('c', 'expert');
            yield $offScale;
        })());

        self::assertSame([$elsewhere, $offScale], $proficiencies->ignored);
        self::assertSame('expert', $proficiencies->of('c')->level);
    }

    public function testAnUnknownCompetencyIsRefused(): void
    {
        $proficiencies = new ProficiencyCalculator()->evaluate(self::framework(), []);

        $this->expectException(UnknownCompetency::class);
        $this->expectExceptionMessageIsOrContains('The framework "fw" holds no competency "zz".');

        $proficiencies->of('zz');
    }

    public function testAnAllRuleOnALeafNeverAggregates(): void
    {
        $framework = new Framework('leaf', 'Leaf', Scale::binary(), [new Competency('l', 'Leaf')]);

        self::assertFalse(new ProficiencyCalculator()->evaluate($framework, [])->isProficient('l'));
    }
}
