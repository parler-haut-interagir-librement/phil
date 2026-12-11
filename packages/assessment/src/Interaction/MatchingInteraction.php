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
 * Each of 2 to 30 premises matched to one of 2 to 30 targets; a target may answer several premises, or none. The
 * targets are shown in the order of the attempt's seed. All or nothing, or a share per premise matched right.
 */
final readonly class MatchingInteraction implements Interaction
{
    /**
     * @param list<Choice>             $premises
     * @param list<Choice>             $targets
     * @param array<array-key, string> $pairs    the target of each premise; an identifier of digits is a whole-number key
     */
    public function __construct(
        public array $premises,
        public array $targets,
        public array $pairs,
        public PartialCredit $partialCredit = PartialCredit::AllOrNothing,
    ) {
        $premiseIds = Choice::ids($premises, 'premises', 2, 30);
        $targetIds = Choice::ids($targets, 'targets', 2, 30);
        $paired = array_map(strval(...), array_keys($pairs));
        sort($paired);
        sort($premiseIds);

        if ($paired !== $premiseIds || [] !== array_diff($pairs, $targetIds)) {
            throw InvalidQuestion::because('Each premise of a matching question is paired with one of its targets.');
        }

        if (!\in_array($partialCredit, QuestionType::Matching->partialCredits(), true)) {
            throw InvalidQuestion::because(\sprintf('A matching question does not share its points as "%s".', $partialCredit->value));
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::Matching;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return $this->partialCredit;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        if (!\is_array($input)) {
            throw InvalidAnswer::because('not_pairs');
        }

        $targets = array_map(static fn (Choice $choice): string => $choice->id, $this->targets);
        $matched = [];

        foreach ($this->premises as $premise) {
            $target = $input[$premise->id] ?? '';

            if (!\is_string($target) || ('' !== $target && !\in_array($target, $targets, true))) {
                throw InvalidAnswer::because('unknown_target');
            }

            if ('' !== $target) {
                $matched[$premise->id] = $target;
            }
        }

        if ([] === $matched) {
            throw InvalidAnswer::because('no_pair');
        }

        return new Answer($matched);
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $given = $answer->map();
        $right = 0;

        foreach ($this->pairs as $premise => $target) {
            if (($given[$premise] ?? null) === $target) {
                ++$right;
            }
        }

        $total = \count($this->pairs);
        $steps = [new Step('matching.right', ['count' => $right, 'of' => $total])];

        if ($right === $total || PartialCredit::PerPart === $this->partialCredit) {
            return Credit::of(Fraction::of($right, $total), $steps);
        }

        return Credit::none($steps);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        $targets = [];

        foreach ($this->targets as $target) {
            $targets[$target->id] = $target;
        }

        return [
            'premises' => Fields::writeChoices($this->premises),
            'targets' => Fields::writeChoices(array_map(static fn (string $id): Choice => $targets[$id], TextMatch::shuffle(array_keys($targets), $seed))),
        ];
    }

    #[Override]
    public function solution(): array
    {
        return ['pairs' => $this->pairs];
    }

    #[Override]
    public function toArray(): array
    {
        return [
            'premises' => Fields::writeChoices($this->premises),
            'targets' => Fields::writeChoices($this->targets),
            'pairs' => $this->pairs,
            'partial_credit' => $this->partialCredit->value,
        ];
    }

    public static function fromFields(Fields $fields): self
    {
        return new self($fields->choices('premises'), $fields->choices('targets'), $fields->stringMap('pairs'), PartialCreditReader::read($fields, QuestionType::Matching));
    }
}
