<?php

declare(strict_types=1);

namespace Phil\Assessment\Format;

use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Definition\AssessmentItem;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\BehaviourMode;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Score\Decimal;

/**
 * An assessment and an accommodation as the fields of the exchange format, written and read back the same.
 */
final class AssessmentFormat
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(Assessment $assessment): array
    {
        $behaviour = $assessment->behaviour;
        $fields = [
            'id' => $assessment->id,
            'title' => $assessment->title,
            'items' => array_map(static fn (AssessmentItem $item): array => ['question' => $item->question, 'points' => $item->points->toString()], $assessment->items),
            'behaviour' => $behaviour->isInteractive()
                ? ['mode' => $behaviour->mode->value, 'max_tries' => $behaviour->maxTries, 'penalty' => $behaviour->penalty->toString()]
                : ['mode' => $behaviour->mode->value, 'certainty' => $behaviour->certainty],
        ];

        if (null !== $assessment->timeLimit) {
            $fields['time_limit'] = $assessment->timeLimit;
        }

        if (null !== $assessment->maxAttempts) {
            $fields['max_attempts'] = $assessment->maxAttempts;
        }

        if ($assessment->passMark instanceof Decimal) {
            $fields['pass_mark'] = $assessment->passMark->toString();
        }

        return $fields;
    }

    /**
     * @throws InvalidDocument when a field is missing, of the wrong shape, or breaks a rule of the assessment
     */
    public static function fromArray(mixed $data, string $path = 'assessment'): Assessment
    {
        $fields = Fields::of($data, $path);

        try {
            $items = [];

            foreach ($fields->list('items') as $index => $item) {
                $itemFields = Fields::of($item, $path.'.items['.$index.']');
                $items[] = new AssessmentItem($itemFields->string('question'), $itemFields->decimal('points'));
            }

            return new Assessment(
                $fields->string('id'),
                $fields->string('title'),
                $items,
                self::behaviour($fields->child('behaviour')),
                $fields->nullableInt('time_limit'),
                $fields->nullableInt('max_attempts'),
                $fields->nullableDecimal('pass_mark'),
            );
        } catch (InvalidQuestion $invalidQuestion) {
            throw InvalidDocument::at($path, $invalidQuestion->getMessage());
        }
    }

    /**
     * @return array{person: string, extra_seconds: int, extra_tries: int}
     */
    public static function accommodationToArray(Accommodation $accommodation): array
    {
        return ['person' => $accommodation->person, 'extra_seconds' => $accommodation->extraSeconds, 'extra_tries' => $accommodation->extraTries];
    }

    /**
     * @throws InvalidDocument when a field is missing or of the wrong shape
     */
    public static function accommodationFromArray(mixed $data, string $path = 'accommodation'): Accommodation
    {
        $fields = Fields::of($data, $path);

        try {
            return new Accommodation($fields->string('person'), $fields->optionalInt('extra_seconds', 0), $fields->optionalInt('extra_tries', 0));
        } catch (InvalidQuestion $invalidQuestion) {
            throw InvalidDocument::at($path, $invalidQuestion->getMessage());
        }
    }

    private static function behaviour(Fields $fields): Behaviour
    {
        return match (BehaviourMode::tryFrom($fields->string('mode'))) {
            BehaviourMode::Deferred => Behaviour::deferred($fields->bool('certainty')),
            BehaviourMode::Interactive => Behaviour::interactive($fields->optionalInt('max_tries', 3), $fields->nullableDecimal('penalty')),
            null => throw InvalidDocument::at($fields->path().'.mode', 'is "deferred" or "interactive"'),
        };
    }
}
