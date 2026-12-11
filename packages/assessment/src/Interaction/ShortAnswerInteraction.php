<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Override;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;
use Phil\Assessment\Score\Fraction;
use Phil\Assessment\Score\Step;

/**
 * A few words compared to 1 to 20 accepted patterns, in the case of the answer or not. The answer gets the share of the
 * best pattern it matches; all or nothing accepts only patterns worth all the points, per part also those worth less.
 */
final readonly class ShortAnswerInteraction implements Interaction
{
    public const int MAX_PATTERNS = 20;

    /**
     * @param list<AnswerPattern> $patterns
     */
    public function __construct(
        public array $patterns,
        public bool $caseSensitive = false,
        public int $maxLength = 200,
        public PartialCredit $partialCredit = PartialCredit::AllOrNothing,
    ) {
        if ([] === $patterns || \count($patterns) > self::MAX_PATTERNS) {
            throw InvalidQuestion::because(\sprintf('A short answer accepts 1 to %d patterns.', self::MAX_PATTERNS));
        }

        if ($maxLength < 1 || $maxLength > 1000) {
            throw InvalidQuestion::because('A short answer is 1 to 1000 characters long at most.');
        }

        if (!\in_array($partialCredit, QuestionType::ShortAnswer->partialCredits(), true)) {
            throw InvalidQuestion::because(\sprintf('A short_answer question does not share its points as "%s".', $partialCredit->value));
        }

        foreach ($patterns as $pattern) {
            if (PartialCredit::AllOrNothing === $partialCredit && 100 !== $pattern->percent) {
                throw InvalidQuestion::because('A short answer marked all or nothing accepts only patterns worth 100 percent.');
            }
        }
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::ShortAnswer;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return $this->partialCredit;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        return new Answer(TextMatch::answer($input, $this->maxLength));
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        $best = null;

        foreach ($this->patterns as $index => $pattern) {
            // Of two patterns worth as much, the first one written is the one said.
            if (TextMatch::matches($pattern->pattern, $answer->text(), $this->caseSensitive) && (null === $best || $pattern->percent > $this->patterns[$best]->percent)) {
                $best = $index;
            }
        }

        if (null === $best) {
            return Credit::none([new Step('short_answer.no_match')]);
        }

        $percent = $this->patterns[$best]->percent;

        return Credit::of(Fraction::percent($percent), [new Step('short_answer.match', ['pattern' => $best + 1, 'percent' => $percent])]);
    }

    #[Override]
    public function presentation(string $seed): array
    {
        return ['max_length' => $this->maxLength];
    }

    #[Override]
    public function solution(): array
    {
        return ['patterns' => array_map(static fn (AnswerPattern $pattern): array => ['pattern' => $pattern->pattern, 'percent' => $pattern->percent], $this->patterns)];
    }

    #[Override]
    public function toArray(): array
    {
        return [
            'patterns' => array_map(static fn (AnswerPattern $pattern): array => ['pattern' => $pattern->pattern, 'percent' => $pattern->percent], $this->patterns),
            'case_sensitive' => $this->caseSensitive,
            'max_length' => $this->maxLength,
            'partial_credit' => $this->partialCredit->value,
        ];
    }

    public static function fromFields(Fields $fields): self
    {
        $patterns = [];

        foreach ($fields->list('patterns') as $index => $item) {
            $pattern = Fields::of($item, $fields->path().'.patterns['.$index.']');
            $patterns[] = new AnswerPattern($pattern->string('pattern'), $pattern->optionalInt('percent', 100));
        }

        return new self($patterns, $fields->bool('case_sensitive'), $fields->optionalInt('max_length', 200), PartialCreditReader::read($fields, QuestionType::ShortAnswer));
    }
}
