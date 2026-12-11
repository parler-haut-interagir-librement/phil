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

/**
 * A free text of at most 1 to 50,000 characters that a person marks by hand, with the guidance the markers read — never
 * shown to the person who answers; the library never marks it.
 */
final readonly class EssayInteraction implements Interaction
{
    public const int MAX_GUIDANCE = 10_000;

    public function __construct(
        public int $maxLength = 10_000,
        public string $guidance = '',
    ) {
        if ($maxLength < 1 || $maxLength > 50_000) {
            throw InvalidQuestion::because('An essay is 1 to 50,000 characters long at most.');
        }

        Identifier::text($guidance, 'guidance of an essay', self::MAX_GUIDANCE, true);
    }

    #[Override]
    public function type(): QuestionType
    {
        return QuestionType::Essay;
    }

    #[Override]
    public function partialCredit(): PartialCredit
    {
        return PartialCredit::PerPart;
    }

    #[Override]
    public function answer(mixed $input): Answer
    {
        $text = TextMatch::answer($input, $this->maxLength);

        if ('' === trim($text)) {
            throw InvalidAnswer::because('empty');
        }

        return new Answer($text);
    }

    #[Override]
    public function score(Answer $answer): Credit
    {
        return Credit::pending();
    }

    #[Override]
    public function presentation(string $seed): array
    {
        return ['max_length' => $this->maxLength];
    }

    #[Override]
    public function solution(): array
    {
        return [];
    }

    #[Override]
    public function toArray(): array
    {
        return ['max_length' => $this->maxLength, 'guidance' => $this->guidance];
    }

    public static function fromFields(Fields $fields): self
    {
        return new self($fields->optionalInt('max_length', 10_000), $fields->optionalString('guidance'));
    }
}
