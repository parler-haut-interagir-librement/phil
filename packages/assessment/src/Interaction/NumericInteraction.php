<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Override;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Step;

/**
 * A number within a tolerance of the expected one, both exact decimals: 3.14 with a tolerance of 0.01 accepts 3.13 to
 * 3.15, both ends included. The answer is read with a point or a comma, never as a float.
 *
 * A question may name the unit of its expected number; an answer without a unit is in it. When the question admits
 * equivalent units, an answer in another unit of the same dimension is converted before it is compared: 150 cm for
 * 1.5 m. An answer in a unit of another dimension, or in another unit the question does not admit, earns nothing, with
 * the step that says why.
 */
final readonly class NumericInteraction implements Interaction
{
    public function __construct(
        public Decimal $expected,
        public Decimal $tolerance,
        public ?Unit $unit = null,
        public bool $equivalentUnits = false,
    ) {
        if ($tolerance->isNegative()) {
            throw InvalidQuestion::because('The tolerance of a numeric question is zero or more.');
        }

        if ($equivalentUnits && !$unit instanceof Unit) {
            throw InvalidQuestion::because('Only a numeric question with a unit admits equivalent units.');
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::Numeric;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return PartialCredit::AllOrNothing;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        if (!\is_string($input)) {
            throw InvalidAnswer::because('not_a_number');
        }

        $number = trim($input);
        $symbol = null;

        if ($this->unit instanceof Unit && 1 === preg_match('/^(.*?)\s*([a-zA-Z]+)$/D', $number, $parts)) {
            [, $number, $symbol] = $parts;
            $symbol = Unit::tryFrom($symbol)->symbol ?? throw InvalidAnswer::because('unknown_unit');
        }

        try {
            $quantity = Decimal::of(strtr($number, ',', '.'))->toString();
        } catch (InvalidDecimal) {
            throw InvalidAnswer::because('not_a_number');
        }

        return new Answer(null === $symbol ? $quantity : $quantity.' '.$symbol);
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $parts = explode(' ', $answer->text(), 2);
        $quantity = Decimal::of($parts[0]);
        $symbol = $parts[1] ?? null;
        $given = null === $symbol ? $this->unit : Unit::tryFrom($symbol);
        $steps = [];

        if (null !== $symbol && $this->unit instanceof Unit && $given?->symbol !== $this->unit->symbol) {
            if (!$given instanceof Unit || (!$this->equivalentUnits && $given->dimension === $this->unit->dimension)) {
                return Credit::none([new Step('numeric.unit_refused', ['unit' => $symbol, 'expected' => $this->unit->symbol])]);
            }

            if ($given->dimension !== $this->unit->dimension) {
                return Credit::none([new Step('numeric.dimension', ['unit' => $given->symbol, 'dimension' => $given->dimension->value, 'expected' => $this->unit->dimension->value])]);
            }

            try {
                $converted = $given->convert($quantity, $this->unit);
            } catch (InvalidDecimal) {
                return Credit::none([new Step('numeric.outside', ['tolerance' => $this->tolerance->toString()])]);
            }

            $steps[] = new Step('numeric.converted', ['from' => $answer->text(), 'to' => $converted->toString().' '.$this->unit->symbol]);
            $quantity = $converted;
        }

        $parameters = ['tolerance' => $this->tolerance->toString()];

        return $quantity->minus($this->expected)->abs()->isGreaterThan($this->tolerance)
            ? Credit::none([...$steps, new Step('numeric.outside', $parameters)])
            : Credit::full([...$steps, new Step('numeric.within', $parameters)]);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        return $this->unit instanceof Unit ? ['unit' => $this->unit->symbol] : [];
    }

    #[Override]
    public function solution(): array
    {
        return ['expected' => $this->expected->toString(), 'tolerance' => $this->tolerance->toString(), ...$this->unitFields()];
    }

    #[Override]
    public function toArray(): array
    {
        return ['expected' => $this->expected->toString(), 'tolerance' => $this->tolerance->toString(), ...$this->unitFields()];
    }

    public static function fromFields(Fields $fields): self
    {
        $symbol = $fields->nullableString('unit');
        $unit = null === $symbol ? null : (Unit::tryFrom($symbol) ?? throw InvalidQuestion::because(\sprintf('A numeric question takes one of the units %s.', implode(', ', Unit::symbols()))));

        return new self($fields->decimal('expected'), $fields->has('tolerance') ? $fields->decimal('tolerance') : Decimal::zero(), $unit, $fields->bool('equivalent_units'));
    }

    /**
     * @return array{unit?: string, equivalent_units?: true}
     */
    private function unitFields(): array
    {
        if (!$this->unit instanceof Unit) {
            return [];
        }

        return $this->equivalentUnits ? ['unit' => $this->unit->symbol, 'equivalent_units' => true] : ['unit' => $this->unit->symbol];
    }
}
