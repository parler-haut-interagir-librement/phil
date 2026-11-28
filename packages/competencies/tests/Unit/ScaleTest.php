<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use Phil\Competencies\Exception\InvalidScale;
use Phil\Competencies\Scale;
use Phil\Competencies\ScaleLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Scale::class)]
#[CoversClass(ScaleLevel::class)]
#[CoversClass(InvalidScale::class)]
final class ScaleTest extends TestCase
{
    private function fourLevels(): Scale
    {
        return new Scale('four', [
            new ScaleLevel('novice', 'Novice'),
            new ScaleLevel('beginner', 'Beginner'),
            new ScaleLevel('competent', 'Competent', true),
            new ScaleLevel('expert', 'Expert', true),
        ]);
    }

    public function testLevelsAreRankedFromTheLowest(): void
    {
        $scale = $this->fourLevels();

        self::assertSame('four', $scale->id);
        self::assertSame(['novice', 'beginner', 'competent', 'expert'], array_map(static fn (ScaleLevel $level): string => $level->code, $scale->levels));
        self::assertSame(0, $scale->rankOf('novice'));
        self::assertSame(3, $scale->rankOf('expert'));
        self::assertSame('Competent', $scale->level('competent')->name);
        self::assertSame('competent', $scale->firstProficient()->code);
        self::assertTrue($scale->has('beginner'));
        self::assertFalse($scale->has('master'));
        self::assertFalse($scale->isProficient('beginner'));
        self::assertTrue($scale->isProficient('competent'));
        self::assertTrue($scale->isProficient('expert'));
    }

    public function testALevelReachesItselfAndTheLevelsBelow(): void
    {
        $scale = $this->fourLevels();

        self::assertTrue($scale->reaches('competent', 'competent'));
        self::assertTrue($scale->reaches('expert', 'competent'));
        self::assertFalse($scale->reaches('beginner', 'competent'));
    }

    public function testAnUnknownLevelIsRefused(): void
    {
        $this->expectException(InvalidScale::class);
        $this->expectExceptionMessageIsOrContains('The scale "four" holds no level "master".');

        $this->fourLevels()->rankOf('master');
    }

    public function testTheBinaryScale(): void
    {
        $scale = Scale::binary();

        self::assertSame('binary', $scale->id);
        self::assertCount(2, $scale->levels);
        self::assertSame('not-yet', $scale->levels[0]->code);
        self::assertSame('Not yet proficient', $scale->levels[0]->name);
        self::assertFalse($scale->levels[0]->proficient);
        self::assertSame('Proficient', $scale->levels[1]->name);
        self::assertSame('proficient', $scale->firstProficient()->code);
    }

    public function testTwentyLevelsAreAccepted(): void
    {
        $levels = [];

        for ($i = 1; $i <= 20; ++$i) {
            $levels[] = new ScaleLevel('l'.$i, 'Level '.$i, $i > 10);
        }

        self::assertCount(20, new Scale('long', $levels)->levels);
    }

    public function testTwentyOneLevelsAreRefused(): void
    {
        $levels = [];

        for ($i = 1; $i <= 21; ++$i) {
            $levels[] = new ScaleLevel('l'.$i, 'Level '.$i, true);
        }

        $this->expectExceptionMessageIsOrContains('The scale is refused: the scale "long" holds 21 levels; a scale holds from 2 to 20.');

        new Scale('long', $levels);
    }

    public function testOneLevelIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('holds 1 levels; a scale holds from 2 to 20');

        new Scale('short', [new ScaleLevel('yes', 'Yes', true)]);
    }

    public function testAScaleOfProficientLevelsOnlyIsAccepted(): void
    {
        $scale = new Scale('all', [new ScaleLevel('a', 'A', true), new ScaleLevel('b', 'B', true)]);

        self::assertSame('a', $scale->firstProficient()->code);
    }

    public function testARepeatedLevelIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the scale "twice" holds the level "a" twice');

        new Scale('twice', [new ScaleLevel('a', 'A'), new ScaleLevel('a', 'Again', true)]);
    }

    public function testANonProficientLevelAboveAProficientOneIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the level "c" of the scale "mixed" is not proficient but above a proficient one');

        new Scale('mixed', [new ScaleLevel('a', 'A'), new ScaleLevel('b', 'B', true), new ScaleLevel('c', 'C')]);
    }

    public function testAScaleWithoutAProficientLevelIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the scale "none" has no proficient level');

        new Scale('none', [new ScaleLevel('a', 'A'), new ScaleLevel('b', 'B')]);
    }

    public function testABadIdentifierIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('The scale is refused: its identifier is empty.');

        new Scale('', [new ScaleLevel('a', 'A'), new ScaleLevel('b', 'B', true)]);
    }

    public function testALevelWithABadCodeIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('The scale is refused: the code of a level holds a control character.');

        new ScaleLevel("a\n", 'A');
    }

    public function testALevelWithoutANameIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('The scale is refused: the name of the level "a" is empty.');

        new ScaleLevel('a', ' ');
    }

    public function testALevelNameIsBounded(): void
    {
        self::assertSame(255, \strlen(new ScaleLevel('a', str_repeat('n', 255))->name));

        $this->expectExceptionMessageIsOrContains('is longer than 255 bytes');

        new ScaleLevel('a', str_repeat('n', 256));
    }
}
