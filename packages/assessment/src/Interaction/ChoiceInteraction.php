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
 * One choice or several among 2 to 50, in the order the author wrote them. A single choice is right or wrong; several
 * are all or nothing, or the right ones chosen minus the wrong ones, out of the right ones, never below zero.
 *
 * A single choice may show each attempt only some of its choices: the right one and wrong ones drawn by the attempt's
 * seed, still in the author's order. A pool too small for the draw shows every choice and reports its shortfall.
 */
final readonly class ChoiceInteraction implements Interaction
{
    /**
     * @param list<Choice> $choices
     * @param list<string> $correct the identifiers of the right choices
     * @param int|null     $draw    how many choices each attempt shows, the right one among them; null shows them all
     */
    public function __construct(
        public array $choices,
        public array $correct,
        public bool $multiple = false,
        public PartialCredit $partialCredit = PartialCredit::AllOrNothing,
        public ?int $draw = null,
    ) {
        $ids = Choice::ids($choices, 'choices');

        if ([] === $correct || [] !== array_diff($correct, $ids) || \count(array_unique($correct)) !== \count($correct)) {
            throw InvalidQuestion::because('The right choices are distinct choices of the question, one at least.');
        }

        if (!$multiple && 1 !== \count($correct)) {
            throw InvalidQuestion::because('A single choice has exactly one right choice.');
        }

        if (!\in_array($partialCredit, $this->type()->partialCredits(), true)) {
            throw InvalidQuestion::because(\sprintf('A %s question does not share its points as "%s".', $this->type()->value, $partialCredit->value));
        }

        if (null !== $draw && ($multiple || $draw < 2)) {
            throw InvalidQuestion::because('Only a single choice draws its choices, two at least.');
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return $this->multiple ? QuestionType::MultipleChoice : QuestionType::SingleChoice;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return $this->partialCredit;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        $chosen = \is_string($input) ? [$input] : $input;

        if (!\is_array($chosen) || !array_is_list($chosen) || [] === $chosen) {
            throw InvalidAnswer::because('no_choice');
        }

        $ids = array_map(static fn (Choice $choice): string => $choice->id, $this->choices);
        $selected = [];

        foreach ($chosen as $id) {
            if (!\is_string($id) || !\in_array($id, $ids, true)) {
                throw InvalidAnswer::because('unknown_choice');
            }

            $selected[$id] = $id;
        }

        if (!$this->multiple && 1 !== \count($selected)) {
            throw InvalidAnswer::because('one_choice');
        }

        // Kept in the order of the question, so that two answers choosing the same are equal.
        return new Answer(array_values(array_filter($ids, static fn (string $id): bool => isset($selected[$id]))));
    }

    /**
     * Reads an answer as answer() does, refusing a choice the attempt of this seed was not shown.
     *
     * @throws InvalidAnswer when it is not an answer of this question, or chooses a choice left out of the draw
     */
    public function answerShown(mixed $input, string $seed): Answer
    {
        $answer = $this->answer($input);
        $shown = array_map(static fn (Choice $choice): string => $choice->id, $this->shown($seed));

        if ([] !== array_diff($answer->list(), $shown)) {
            throw InvalidAnswer::because('unknown_choice');
        }

        return $answer;
    }

    /**
     * The choices the attempt of this seed shows: every choice, or the right one and the wrong ones the seed draws, in
     * the author's order either way.
     *
     * @return list<Choice>
     */
    public function shown(string $seed): array
    {
        if (null === $this->draw) {
            return $this->choices;
        }

        // Only a single choice draws: its one right choice is always kept.
        $wrong = array_diff(array_map(static fn (Choice $choice): string => $choice->id, $this->choices), $this->correct);
        $kept = array_flip([$this->correct[0], ...\array_slice(TextMatch::shuffle($wrong, $seed), 0, $this->draw - 1)]);

        return array_values(array_filter($this->choices, static fn (Choice $choice): bool => isset($kept[$choice->id])));
    }

    /**
     * How short the pool falls of the draw, for the author to fix before the question is used; null when it is enough.
     */
    public function drawShortfall(): ?DrawShortfall
    {
        return null !== $this->draw && $this->draw > \count($this->choices) ? new DrawShortfall(\count($this->choices), $this->draw) : null;
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $chosen = $answer->list();
        $right = \count(array_intersect($chosen, $this->correct));
        $wrong = \count($chosen) - $right;
        $total = \count($this->correct);
        $steps = [new Step('choice.right', ['count' => $right, 'of' => $total]), new Step('choice.wrong', ['count' => $wrong])];

        if ($right === $total && 0 === $wrong) {
            return Credit::full($steps);
        }

        if (PartialCredit::RightMinusWrong === $this->partialCredit && $right > $wrong) {
            $share = Fraction::of($right - $wrong, $total);

            return Credit::of($share, [...$steps, new Step('partial.right_minus_wrong', ['share' => $share->toString()])]);
        }

        return Credit::none($steps);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        return ['choices' => Fields::writeChoices($this->shown($seed)), 'multiple' => $this->multiple];
    }

    #[Override]
    public function solution(): array
    {
        return ['correct' => $this->correct];
    }

    #[Override]
    public function toArray(): array
    {
        $fields = ['choices' => Fields::writeChoices($this->choices), 'correct' => $this->correct, 'partial_credit' => $this->partialCredit->value];

        return null === $this->draw ? $fields : [...$fields, 'draw' => $this->draw];
    }

    public static function fromFields(Fields $fields, bool $multiple): self
    {
        return new self($fields->choices('choices'), $fields->strings('correct'), $multiple, PartialCreditReader::read($fields, $multiple ? QuestionType::MultipleChoice : QuestionType::SingleChoice), $fields->nullableInt('draw'));
    }
}
