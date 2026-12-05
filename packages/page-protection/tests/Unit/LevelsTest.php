<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use Phil\ContentAccess\Condition\AccessConditions;
use Phil\PageProtection\Exception\InvalidLevels;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels;
use Phil\PageProtection\Tests\Unit\Fixture\Catalogue;
use Phil\Rules\Condition\All;
use Phil\Rules\Condition\Leaf;
use Phil\Rules\Exception\InvalidRule;
use Phil\Rules\Exception\LimitExceeded;
use Phil\Rules\Limits;
use Phil\Rules\Rule;
use Phil\Rules\Type\ConditionTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Level::class)]
#[CoversClass(Levels::class)]
#[CoversClass(InvalidLevels::class)]
final class LevelsTest extends TestCase
{
    public function testTheOrderRanksTheLevels(): void
    {
        $levels = Catalogue::levels();

        self::assertSame(['autoconfirmed', 'supporter', 'sysop'], $levels->names());
        self::assertSame(0, $levels->rank('autoconfirmed'));
        self::assertSame(1, $levels->rank('supporter'));
        self::assertSame(2, $levels->rank('sysop'));
        self::assertSame('sysop', $levels->strictest()->name);
    }

    public function testALevelOutsideTheCatalogueRanksAboveEveryOther(): void
    {
        $levels = Catalogue::levels();

        self::assertSame(3, $levels->rank('retired'));
        self::assertFalse($levels->has('retired'));
        self::assertNull($levels->get('retired'));
    }

    public function testALevelIsFoundByName(): void
    {
        $levels = Catalogue::levels();

        self::assertTrue($levels->has('supporter'));
        self::assertSame('supporter', $levels->get('supporter')?->name);
    }

    public function testOneLevelIsACatalogue(): void
    {
        $levels = new Levels(Level::of('only', new Leaf('access.member')));

        self::assertSame('only', $levels->strictest()->name);
        self::assertSame(['only'], $levels->names());
        self::assertSame(1, $levels->rank('other'));
    }

    public function testThirtyTwoLevelsAreACatalogue(): void
    {
        $levels = new Levels(...$this->many(32));

        self::assertSame('level-31', $levels->strictest()->name);
        self::assertSame(31, $levels->rank('level-31'));
    }

    public function testAnEmptyCatalogueThrows(): void
    {
        $this->expectException(InvalidLevels::class);
        $this->expectExceptionMessageIsOrContains('A catalogue holds between 1 and 32 levels.');

        new Levels();
    }

    public function testThirtyThreeLevelsThrow(): void
    {
        $this->expectException(InvalidLevels::class);
        $this->expectExceptionMessageIsOrContains('A catalogue holds between 1 and 32 levels.');

        new Levels(...$this->many(33));
    }

    public function testALevelGivenTwiceThrows(): void
    {
        $this->expectException(InvalidLevels::class);
        $this->expectExceptionMessageIsOrContains('The level "a" is given twice.');

        new Levels(Level::of('a', new Leaf('access.member')), Level::of('b', new Leaf('access.member')), Level::of('a', new Leaf('access.member')));
    }

    public function testTheKeysOfTheLevelsDoNotRankThem(): void
    {
        $levels = new Levels(...['z' => Level::of('first', new Leaf('access.member')), 'a' => Level::of('second', new Leaf('access.member'))]);

        self::assertSame(0, $levels->rank('first'));
        self::assertSame(1, $levels->rank('second'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function names(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Sysop'];
        yield 'leading dash' => ['-sysop'];
        yield 'space' => ['sys op'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'new line' => ["sysop\n"];
    }

    #[DataProvider('names')]
    public function testANameThatIsNotAnIdentifierThrows(string $name): void
    {
        $this->expectException(InvalidLevels::class);
        $this->expectExceptionMessageMatches('/^The level name ".*" is not a lowercase identifier of at most 64 characters\.$/');

        Level::of($name, new Leaf('access.member'));
    }

    public function testTheNameIsEscapedInTheMessage(): void
    {
        $this->expectExceptionMessageIsOrContains('The level name "sysop\n" is not');

        Level::of("sysop\n", new Leaf('access.member'));
    }

    public function testTheLongestNameIsAccepted(): void
    {
        self::assertSame(str_repeat('a', 64), Level::of(str_repeat('a', 64), new Leaf('access.member'))->name);
        self::assertSame('trust:2_full.x-y', Level::of('trust:2_full.x-y', new Leaf('access.member'))->name);
    }

    public function testALevelReadsTheConditionsOfAccess(): void
    {
        $level = Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']]));

        self::assertSame(['access.role'], $level->rule->typeNames());
        self::assertTrue($level->rule->types->has('fact.equals'));
    }

    public function testALevelAddsTheConditionsOfAccessToARegistry(): void
    {
        $level = Level::of('custom', new Leaf('access.member'), new ConditionTypes());

        self::assertFalse($level->rule->types->has('fact.equals'));
        self::assertTrue($level->rule->types->has('access.member'));
    }

    public function testALevelKeepsItsLimits(): void
    {
        $this->expectException(LimitExceeded::class);

        Level::of('deep', new All(new All(new Leaf('access.member'))), limits: new Limits(maxDepth: 2));
    }

    public function testALevelRefusesAnUnknownType(): void
    {
        $this->expectException(InvalidRule::class);

        Level::of('custom', new Leaf('unknown.type'));
    }

    public function testALevelTakesARuleBuiltElsewhere(): void
    {
        $rule = new Rule(new Leaf('access.member'), AccessConditions::types());

        self::assertSame($rule, new Level('member', $rule)->rule);
    }

    /**
     * @return list<Level>
     */
    private function many(int $count): array
    {
        $levels = [];

        for ($i = 0; $i < $count; ++$i) {
            $levels[] = Level::of('level-'.$i, new Leaf('access.member'));
        }

        return $levels;
    }
}
