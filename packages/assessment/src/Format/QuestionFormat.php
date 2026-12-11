<?php

declare(strict_types=1);

namespace Phil\Assessment\Format;

use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Interaction\ChoiceInteraction;
use Phil\Assessment\Interaction\ClozeInteraction;
use Phil\Assessment\Interaction\EssayInteraction;
use Phil\Assessment\Interaction\Interaction;
use Phil\Assessment\Interaction\MatchingInteraction;
use Phil\Assessment\Interaction\NumericInteraction;
use Phil\Assessment\Interaction\OrderingInteraction;
use Phil\Assessment\Interaction\ShortAnswerInteraction;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Question\Stimulus;

/**
 * A question and a stimulus as the fields of the exchange format, written and read back the same.
 */
final class QuestionFormat
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(Question $question): array
    {
        $fields = ['id' => $question->id, 'version' => $question->version, 'type' => $question->type()->value, 'stem' => $question->stem];

        if ('' !== $question->feedback) {
            $fields['feedback'] = $question->feedback;
        }

        if (null !== $question->stimulus) {
            $fields['stimulus'] = $question->stimulus;
        }

        if ([] !== $question->tags) {
            $fields['tags'] = $question->tags;
        }

        return [...$fields, ...$question->interaction->toArray()];
    }

    /**
     * @throws InvalidDocument when a field is missing, of the wrong shape, or breaks a rule of the question
     */
    public static function fromArray(mixed $data, string $path = 'question'): Question
    {
        $fields = Fields::of($data, $path);

        try {
            return new Question(
                $fields->string('id'),
                $fields->optionalInt('version', 1),
                $fields->string('stem'),
                self::interaction($fields),
                $fields->optionalString('feedback'),
                $fields->nullableString('stimulus'),
                $fields->strings('tags', true),
            );
        } catch (InvalidQuestion $invalidQuestion) {
            throw InvalidDocument::at($path, $invalidQuestion->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function stimulusToArray(Stimulus $stimulus): array
    {
        return ['id' => $stimulus->id, 'version' => $stimulus->version, 'title' => $stimulus->title, 'text' => $stimulus->text];
    }

    /**
     * @throws InvalidDocument when a field is missing or of the wrong shape
     */
    public static function stimulusFromArray(mixed $data, string $path = 'stimulus'): Stimulus
    {
        $fields = Fields::of($data, $path);

        try {
            return new Stimulus($fields->string('id'), $fields->optionalInt('version', 1), $fields->optionalString('title'), $fields->string('text'));
        } catch (InvalidQuestion $invalidQuestion) {
            throw InvalidDocument::at($path, $invalidQuestion->getMessage());
        }
    }

    private static function interaction(Fields $fields): Interaction
    {
        $type = QuestionType::tryFrom($fields->string('type')) ?? throw InvalidDocument::at($fields->path().'.type', 'is not a type of question');

        return match ($type) {
            QuestionType::SingleChoice => ChoiceInteraction::fromFields($fields, false),
            QuestionType::MultipleChoice => ChoiceInteraction::fromFields($fields, true),
            QuestionType::TrueFalse => TrueFalseInteraction::fromFields($fields),
            QuestionType::ShortAnswer => ShortAnswerInteraction::fromFields($fields),
            QuestionType::Numeric => NumericInteraction::fromFields($fields),
            QuestionType::Matching => MatchingInteraction::fromFields($fields),
            QuestionType::Ordering => OrderingInteraction::fromFields($fields),
            QuestionType::Cloze => ClozeInteraction::fromFields($fields),
            QuestionType::Essay => EssayInteraction::fromFields($fields),
        };
    }
}
