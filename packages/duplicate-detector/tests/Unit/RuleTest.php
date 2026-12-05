<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Level;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\DigitsOnly;
use Phil\DuplicateDetector\Rule;
use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rule::class)]
#[CoversClass(InvalidConfiguration::class)]
final class RuleTest extends TestCase
{
    public function testItKeepsItsParts(): void
    {
        $similarity = new JaroWinkler();
        $levels = [new Level(0.9, 0.9, 0.01), new Level(0.0, 0.1, 0.99)];
        $normalizers = [new Casefold()];
        $rule = new Rule('name', $similarity, $levels, $normalizers, true);

        self::assertSame('name', $rule->field);
        self::assertSame($similarity, $rule->similarity);
        self::assertSame($levels, $rule->levels);
        self::assertSame($normalizers, $rule->normalizers);
        self::assertTrue($rule->sensitive);
        self::assertFalse(new Rule('name', $similarity, $levels)->sensitive);
        self::assertSame([], new Rule('name', $similarity, $levels)->normalizers);
    }

    public function testEightLevelsAreAccepted(): void
    {
        $levels = [];

        foreach ([1.0, 0.9, 0.8, 0.7, 0.6, 0.5, 0.4, 0.0] as $atLeast) {
            $levels[] = new Level($atLeast, 0.5, 0.5);
        }

        self::assertCount(8, new Rule('a', new Exact(), $levels)->levels);
    }

    /**
     * @return iterable<string, array{list<Level>, string}>
     */
    public static function refusedLevels(): iterable
    {
        $level = static fn (float $atLeast): Level => new Level($atLeast, 0.5, 0.5);

        yield 'one level' => [[$level(0.0)], 'The rule of "name" has 2 to 8 levels; got 1.'];
        yield 'nine levels' => [array_map($level, [1.0, 0.9, 0.8, 0.7, 0.6, 0.5, 0.4, 0.3, 0.0]), 'The rule of "name" has 2 to 8 levels; got 9.'];
        yield 'loosest first' => [[$level(0.0), $level(0.9), $level(0.0)], 'The levels of the rule of "name" go from the strictest to the loosest.'];
        yield 'equal' => [[$level(0.9), $level(0.9), $level(0.0)], 'The levels of the rule of "name" go from the strictest to the loosest.'];
        yield 'last above zero' => [[$level(0.9), $level(0.1)], 'The last level of the rule of "name" starts at 0, to weigh a disagreement.'];
    }

    /**
     * @param list<Level> $levels
     */
    #[DataProvider('refusedLevels')]
    public function testLevelsOutOfOrderAreRefused(array $levels, string $message): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Rule('name', new Exact(), $levels);
    }

    public function testAFieldNameOutOfItsBoundsIsRefused(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('A rule names a field of 1 to 64 ASCII letters, digits, "_", "." or "-", starting with a letter; got "first name".');

        Rule::agreement('first name', new Exact(), 0.9, 0.1);
    }

    public function testAnAgreementHasTwoLevels(): void
    {
        $normalizers = [new DigitsOnly()];
        $rule = Rule::agreement('phone', new Exact(), 0.9, 0.01, 1.0, $normalizers, true);

        self::assertSame($normalizers, $rule->normalizers);
        self::assertTrue($rule->sensitive);
        self::assertCount(2, $rule->levels);
        self::assertSame([1.0, 0.9, 0.01], [$rule->levels[0]->atLeast, $rule->levels[0]->m, $rule->levels[0]->u]);
        self::assertSame(0.0, $rule->levels[1]->atLeast);
        self::assertEqualsWithDelta(0.1, $rule->levels[1]->m, 1e-12);
        self::assertEqualsWithDelta(0.99, $rule->levels[1]->u, 1e-12);
    }

    public function testAnAgreementStartsAtOneByDefault(): void
    {
        $rule = Rule::agreement('city', new Exact(), 0.9, 0.1);

        self::assertSame(1.0, $rule->levels[0]->atLeast);
        self::assertSame([], $rule->normalizers);
        self::assertFalse($rule->sensitive);
        self::assertSame(0.9, Rule::agreement('city', new Exact(), 0.9, 0.1, 0.9)->levels[0]->atLeast);
    }

    /**
     * @return iterable<string, array{float, string}>
     */
    public static function refusedAgreements(): iterable
    {
        yield 'zero' => [0.0, '0'];
        yield 'above one' => [1.5, '1.5'];
        yield 'not a number' => [\NAN, 'NAN'];
    }

    #[DataProvider('refusedAgreements')]
    public function testAnAgreementStartsAboveZeroAndUpToOne(float $atLeast, string $got): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains('The agreement of the rule of "city" starts at a similarity above 0 and up to 1; got '.$got.'.');

        Rule::agreement('city', new Exact(), 0.9, 0.1, $atLeast);
    }

    public function testNormalizingAppliesEachNormalizerInOrder(): void
    {
        $rule = Rule::agreement('phone', new Exact(), 0.9, 0.1, normalizers: [new Casefold(), new DigitsOnly()]);

        self::assertSame('5145550199', $rule->normalize(' (514) 555-0199 '));
        self::assertNull($rule->normalize(null));
        self::assertNull($rule->normalize('no digits'));
        self::assertNull(Rule::agreement('name', new Exact(), 0.9, 0.1)->normalize(" \t "));
        self::assertSame(' a ', Rule::agreement('name', new Exact(), 0.9, 0.1)->normalize(' a '));
    }

    public function testTheLevelOfASimilarityIsTheFirstItReaches(): void
    {
        $rule = new Rule('name', new JaroWinkler(), [new Level(0.95, 0.9, 0.01), new Level(0.85, 0.05, 0.04), new Level(0.0, 0.05, 0.95)]);

        self::assertSame(0, $rule->level(1.0));
        self::assertSame(0, $rule->level(0.95));
        self::assertSame(1, $rule->level(0.9499));
        self::assertSame(1, $rule->level(0.85));
        self::assertSame(2, $rule->level(0.8499));
        self::assertSame(2, $rule->level(0.0));
    }
}
