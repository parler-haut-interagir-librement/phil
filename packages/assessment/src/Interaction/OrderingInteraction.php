<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Override;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\Choice;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Fraction;
use Phil\Assessment\Score\Step;

/**
 * 2 to 30 items to put back in order, written in the right order and shown in the order of the attempt's seed — never
 * the right one. All or nothing, a share per item at its right position, or a share per transition: each pair of
 * consecutive items that follow each other as in the right order, wherever the pair stands, out of one fewer than the
 * items. "Print, hand out, write, revise" for "write, revise, print, hand out" keeps two transitions out of three.
 */
final readonly class OrderingInteraction implements Interaction
{
    /**
     * @param list<Choice> $items in the right order
     */
    public function __construct(
        public array $items,
        public PartialCredit $partialCredit = PartialCredit::AllOrNothing,
    ) {
        Choice::ids($items, 'items', 2, 30);

        if (!\in_array($partialCredit, QuestionType::Ordering->partialCredits(), true)) {
            throw InvalidQuestion::because(\sprintf('An ordering question does not share its points as "%s".', $partialCredit->value));
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::Ordering;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return $this->partialCredit;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        if (!\is_array($input) || !array_is_list($input)) {
            throw InvalidAnswer::because('not_an_order');
        }

        $expected = $this->ids();
        $sorted = $input;
        sort($sorted);
        sort($expected);

        if ($sorted !== $expected) {
            throw InvalidAnswer::because('not_an_order');
        }

        /** @var list<string> $input sorted, it is the identifiers of the items */
        return new Answer($input);
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $given = $answer->list();

        if (PartialCredit::Transitions === $this->partialCredit) {
            return $this->transitions($given);
        }
        $right = 0;

        foreach ($this->ids() as $position => $id) {
            if (($given[$position] ?? null) === $id) {
                ++$right;
            }
        }

        $total = \count($this->items);
        $steps = [new Step('ordering.right', ['count' => $right, 'of' => $total])];

        if ($right === $total || PartialCredit::PerPart === $this->partialCredit) {
            return Credit::of(Fraction::of($right, $total), $steps);
        }

        return Credit::none($steps);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        $right = $this->ids();
        $shown = TextMatch::shuffle($right, $seed);

        if ($shown === $right) {
            // The seed gave the right order: the first item goes last, so that the screen never shows the answer.
            $shown = [...\array_slice($shown, 1), $shown[0]];
        }

        $items = array_combine($right, $this->items);

        return ['items' => Fields::writeChoices(array_map(static fn (string $id): Choice => $items[$id], $shown))];
    }

    #[Override]
    public function solution(): array
    {
        return ['order' => $this->ids()];
    }

    #[Override]
    public function toArray(): array
    {
        return ['items' => Fields::writeChoices($this->items), 'partial_credit' => $this->partialCredit->value];
    }

    public static function fromFields(Fields $fields): self
    {
        return new self($fields->choices('items'), PartialCreditReader::read($fields, QuestionType::Ordering));
    }

    /**
     * @param list<string> $given
     */
    private function transitions(array $given): Credit
    {
        $right = $this->ids();
        $next = array_combine(\array_slice($right, 0, -1), \array_slice($right, 1));
        $kept = [];

        foreach (\array_slice($given, 0, -1) as $position => $id) {
            if (($next[$id] ?? null) === $given[$position + 1]) {
                // The position of the pair's first item, from 1, for a screen to mark the transition after it.
                $kept[] = $position + 1;
            }
        }

        $total = \count($right) - 1;

        return Credit::of(Fraction::of(\count($kept), $total), [new Step('ordering.transitions', ['count' => \count($kept), 'of' => $total, 'after' => implode(',', $kept)])]);
    }

    /**
     * @return list<string>
     */
    private function ids(): array
    {
        return array_map(static fn (Choice $item): string => $item->id, $this->items);
    }
}
