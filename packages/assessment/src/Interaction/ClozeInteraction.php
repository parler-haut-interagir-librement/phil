<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Override;
use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\Identifier;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Fraction;
use Phil\Assessment\Score\Step;

/**
 * A text with 1 to 30 gaps, each written `[[id]]` once in the text, filled with a few words. All or nothing, or a share
 * per gap filled right. The screen gets the text cut at the gaps, never what they accept.
 */
final readonly class ClozeInteraction implements Interaction
{
    public const int MAX_TEXT = 10_000;

    private const string GAP = '/\[\[([a-z0-9][a-z0-9_.-]{0,63})\]\]/';

    /**
     * @param array<array-key, Gap> $gaps by identifier; an identifier of digits is a whole-number key
     */
    public function __construct(
        public string $text,
        public array $gaps,
        public PartialCredit $partialCredit = PartialCredit::AllOrNothing,
    ) {
        Identifier::text($text, 'text of a cloze question', self::MAX_TEXT);
        preg_match_all(self::GAP, $text, $found);
        $written = $found[1];
        $declared = array_map(strval(...), array_keys($gaps));
        $sortedWritten = $written;
        sort($sortedWritten);
        sort($declared);

        if ([] === $written || \count($written) > 30 || $sortedWritten !== $declared) {
            throw InvalidQuestion::because('Each of the 1 to 30 gaps of a cloze question is written once in its text as [[id]], and declared.');
        }

        if (!\in_array($partialCredit, QuestionType::Cloze->partialCredits(), true)) {
            throw InvalidQuestion::because(\sprintf('A cloze question does not share its points as "%s".', $partialCredit->value));
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::Cloze;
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
            throw InvalidAnswer::because('not_gaps');
        }

        $filled = [];

        foreach (array_keys($this->gaps) as $id) {
            $text = TextMatch::answer($input[$id] ?? '', Gap::MAX_LENGTH);

            if ('' !== trim($text)) {
                $filled[(string) $id] = $text;
            }
        }

        if ([] === $filled) {
            throw InvalidAnswer::because('no_gap');
        }

        return new Answer($filled);
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $given = $answer->map();
        $right = 0;

        foreach ($this->gaps as $id => $gap) {
            if ($gap->accepts($given[$id] ?? '')) {
                ++$right;
            }
        }

        $total = \count($this->gaps);
        $steps = [new Step('cloze.right', ['count' => $right, 'of' => $total])];

        if ($right === $total || PartialCredit::PerPart === $this->partialCredit) {
            return Credit::of(Fraction::of($right, $total), $steps);
        }

        return Credit::none($steps);
    }

    /**
     * The text cut at its gaps: texts and gaps in their order.
     */
    #[Override]
    public function presentation(string $seed): array
    {
        $segments = [];

        $parts = preg_split(self::GAP, $this->text, -1, \PREG_SPLIT_DELIM_CAPTURE);

        foreach (false === $parts ? [] : $parts as $index => $part) {
            $segments[] = 0 === $index % 2 ? ['text' => $part] : ['gap' => $part];
        }

        return ['segments' => $segments];
    }

    #[Override]
    public function solution(): array
    {
        return ['gaps' => array_map(static fn (Gap $gap): array => $gap->accepted, $this->gaps)];
    }

    #[Override]
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'gaps' => array_map(static fn (Gap $gap): array => ['accepted' => $gap->accepted, 'case_sensitive' => $gap->caseSensitive], $this->gaps),
            'partial_credit' => $this->partialCredit->value,
        ];
    }

    public static function fromFields(Fields $fields): self
    {
        $gaps = [];

        foreach ($fields->map('gaps') as $id => $item) {
            $gap = Fields::of($item, $fields->path().'.gaps.'.$id);
            $gaps[$id] = new Gap($gap->strings('accepted'), $gap->bool('case_sensitive'));
        }

        return new self($fields->string('text'), $gaps, PartialCreditReader::read($fields, QuestionType::Cloze));
    }
}
