<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Interaction\Dimension;
use Phil\Assessment\Interaction\NumericInteraction;
use Phil\Assessment\Interaction\Unit;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Step;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(NumericInteraction::class)]
#[CoversClass(Unit::class)]
final class NumericUnitsTest extends TestCase
{
    public function testAnEquivalentUnitIsConvertedBeforeItIsCompared(): void
    {
        $table = $this->table(true);

        $credit = $table->score($table->answer('150 cm'));
        self::assertTrue($credit->isFull());
        self::assertEquals([new Step('numeric.converted', ['from' => '150 cm', 'to' => '1.5 m']), new Step('numeric.within', ['tolerance' => '0'])], $credit->steps);

        $credit = $table->score($table->answer('15cm'));
        self::assertFalse($credit->isFull());
        self::assertEquals([new Step('numeric.converted', ['from' => '15 cm', 'to' => '0.15 m']), new Step('numeric.outside', ['tolerance' => '0'])], $credit->steps);

        $credit = $table->score($table->answer('150 s'));
        self::assertFalse($credit->isFull());
        self::assertEquals([new Step('numeric.dimension', ['unit' => 's', 'dimension' => 'time', 'expected' => 'length'])], $credit->steps);
    }

    public function testAnAnswerWithoutUnitOrInTheQuestionsUnitIsComparedAsItIs(): void
    {
        $table = $this->table(true);

        self::assertSame('1.5', $table->answer(' 1,5 ')->text());
        self::assertSame('1.5 m', $table->answer('1,5 m')->text());
        self::assertEquals([new Step('numeric.within', ['tolerance' => '0'])], $table->score($table->answer('1.5'))->steps);
        self::assertEquals([new Step('numeric.within', ['tolerance' => '0'])], $table->score($table->answer('1.5 m'))->steps);
    }

    public function testAnotherUnitIsRefusedUnlessTheQuestionAdmitsIt(): void
    {
        $table = $this->table(false);

        $credit = $table->score($table->answer('150 cm'));
        self::assertFalse($credit->isFull());
        self::assertEquals([new Step('numeric.unit_refused', ['unit' => 'cm', 'expected' => 'm'])], $credit->steps);
        self::assertEquals([new Step('numeric.dimension', ['unit' => 's', 'dimension' => 'time', 'expected' => 'length'])], $table->score($table->answer('150 s'))->steps);
        self::assertEquals([new Step('numeric.unit_refused', ['unit' => 'yd', 'expected' => 'm'])], $table->score(new Answer('3 yd'))->steps);
    }

    public function testAConversionOutOfBoundsIsOutside(): void
    {
        $road = new NumericInteraction(Decimal::of('1'), Decimal::zero(), Unit::tryFrom('mm'), true);

        self::assertEquals([new Step('numeric.outside', ['tolerance' => '0'])], $road->score($road->answer('999999999 km'))->steps);
    }

    #[TestWith(['150 yd', 'answer.unknown_unit'])]
    #[TestWith(['m', 'answer.not_a_number'])]
    #[TestWith(['1e3 m', 'answer.not_a_number'])]
    public function testAnAnswerNamesAKnownUnit(string $input, string $reason): void
    {
        try {
            $this->table(true)->answer($input);
            self::fail('Refused.');
        } catch (InvalidAnswer $invalidAnswer) {
            self::assertSame($reason, $invalidAnswer->reason);
        }
    }

    public function testAQuestionWithoutUnitReadsNoUnit(): void
    {
        $this->expectExceptionObject(InvalidAnswer::because('not_a_number'));

        new NumericInteraction(Decimal::of('1'), Decimal::zero())->answer('1 m');
    }

    public function testTheUnitIsShownAndKept(): void
    {
        $table = $this->table(true);

        self::assertSame(['unit' => 'm'], $table->presentation('seed'));
        self::assertSame(['expected' => '1.5', 'tolerance' => '0', 'unit' => 'm', 'equivalent_units' => true], $table->solution());
        self::assertSame(['expected' => '1.5', 'tolerance' => '0', 'unit' => 'm', 'equivalent_units' => true], $table->toArray());
        self::assertSame(['expected' => '1.5', 'tolerance' => '0', 'unit' => 'm'], $this->table(false)->toArray());
        self::assertEquals($table, NumericInteraction::fromFields(new Fields($table->toArray(), 'question')));
        self::assertEquals($this->table(false), NumericInteraction::fromFields(new Fields($this->table(false)->toArray(), 'question')));
        self::assertSame([], new NumericInteraction(Decimal::of('1'), Decimal::zero())->presentation('seed'));
    }

    public function testTheRulesOfAUnit(): void
    {
        try {
            new NumericInteraction(Decimal::of('1'), Decimal::zero(), null, true);
            self::fail('Equivalent units need a unit.');
        } catch (InvalidQuestion $invalidQuestion) {
            self::assertSame('Only a numeric question with a unit admits equivalent units.', $invalidQuestion->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('A numeric question takes one of the units mm, cm, dm, m, km, mg, g, kg, t, ms, s, min, h, d, mL, cL, dL, L.');
        NumericInteraction::fromFields(new Fields(['expected' => '1', 'unit' => 'yd'], 'question'));
    }

    public function testUnitsConvertWithinTheirDimension(): void
    {
        $hour = Unit::tryFrom('h');
        $second = Unit::tryFrom('s');
        $litre = Unit::tryFrom('l');
        self::assertInstanceOf(Unit::class, $hour);
        self::assertInstanceOf(Unit::class, $second);
        self::assertInstanceOf(Unit::class, $litre);

        self::assertSame('3600', $hour->convert(Decimal::of('1'), $second)->toString());
        self::assertSame('0.000278', $second->convert(Decimal::of('1'), $hour)->toString());
        self::assertSame(['L', Dimension::Volume], [$litre->symbol, $litre->dimension]);
        self::assertSame('250', $litre->convert(Decimal::of('0.25'), Unit::tryFrom('mL') ?? $litre)->toString());
        self::assertNull(Unit::tryFrom('M'));
        self::assertCount(18, Unit::symbols());

        $this->expectException(InvalidDecimal::class);
        Unit::tryFrom('t')?->convert(Decimal::of('999999999'), Unit::tryFrom('mg') ?? $litre);
    }

    private function table(bool $equivalentUnits): NumericInteraction
    {
        return new NumericInteraction(Decimal::of('1.5'), Decimal::zero(), Unit::tryFrom('m'), $equivalentUnits);
    }
}
