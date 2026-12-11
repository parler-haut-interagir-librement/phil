<?php

declare(strict_types=1);

namespace Phil\Assessment\Format;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\AttemptItem;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Attempt\ItemTry;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\BehaviourMode;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Question\Answer;

/**
 * An attempt as the fields a storage keeps, its instants in UTC to the second, written and read back the same.
 */
final class AttemptFormat
{
    public const string FORMAT = 'phil-assessment-attempt/1';

    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(Attempt $attempt): array
    {
        $behaviour = $attempt->behaviour;

        return [
            'format' => self::FORMAT,
            'id' => $attempt->id,
            'assessment' => $attempt->assessment,
            'person' => $attempt->person,
            'started_at' => self::instant($attempt->startedAt),
            'deadline' => $attempt->deadline instanceof DateTimeImmutable ? self::instant($attempt->deadline) : null,
            'behaviour' => ['mode' => $behaviour->mode->value, 'max_tries' => $behaviour->maxTries, 'penalty' => $behaviour->penalty->toString(), 'certainty' => $behaviour->certainty],
            'tries_allowed' => $attempt->triesAllowed,
            'pass_mark' => $attempt->passMark?->toString(),
            'ended_at' => $attempt->endedAt instanceof DateTimeImmutable ? self::instant($attempt->endedAt) : null,
            'end_reason' => $attempt->endReason?->value,
            'items' => array_map(self::item(...), $attempt->items),
        ];
    }

    /**
     * @throws InvalidDocument when a field is missing or of the wrong shape
     */
    public static function fromArray(mixed $data, string $path = 'attempt'): Attempt
    {
        $fields = Fields::of($data, $path);

        if (self::FORMAT !== $fields->string('format')) {
            throw InvalidDocument::at($path.'.format', 'is not '.self::FORMAT);
        }

        try {
            $behaviourFields = $fields->child('behaviour');
            $behaviour = BehaviourMode::Interactive->value === $behaviourFields->string('mode')
                ? Behaviour::interactive($behaviourFields->int('max_tries'), $behaviourFields->decimal('penalty'))
                : Behaviour::deferred($behaviourFields->bool('certainty'));
            $items = [];

            foreach ($fields->list('items') as $index => $item) {
                $items[] = self::readItem(Fields::of($item, $path.'.items['.$index.']'));
            }

            $reason = $fields->nullableString('end_reason');

            return new Attempt(
                $fields->string('id'),
                $fields->string('assessment'),
                $fields->string('person'),
                self::readInstant($fields, 'started_at'),
                $fields->has('deadline') ? self::readInstant($fields, 'deadline') : null,
                $behaviour,
                $fields->int('tries_allowed'),
                $items,
                $fields->nullableDecimal('pass_mark'),
                $fields->has('ended_at') ? self::readInstant($fields, 'ended_at') : null,
                null === $reason ? null : (EndReason::tryFrom($reason) ?? throw InvalidDocument::at($path.'.end_reason', 'is not a reason of an end')),
            );
        } catch (InvalidQuestion $invalidQuestion) {
            throw InvalidDocument::at($path, $invalidQuestion->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(AttemptItem $item): array
    {
        return [
            'question' => $item->question,
            'version' => $item->version,
            'points' => $item->points->toString(),
            'stimulus' => $item->stimulus,
            'stimulus_version' => $item->stimulusVersion,
            'tries' => array_map(static fn (ItemTry $try): array => ['answer' => $try->answer->value, 'at' => self::instant($try->at), 'certainty' => $try->certainty?->value], $item->tries),
            'manual' => $item->manual instanceof ManualMark ? [
                'mark' => $item->manual->mark->toString(),
                'marker' => $item->manual->marker,
                'at' => self::instant($item->manual->at),
                'comment' => $item->manual->comment,
            ] : null,
        ];
    }

    private static function readItem(Fields $fields): AttemptItem
    {
        $tries = [];

        foreach ($fields->list('tries') as $index => $item) {
            $try = Fields::of($item, $fields->path().'.tries['.$index.']');
            $certainty = $try->nullableInt('certainty');
            $tries[] = new ItemTry(
                self::readAnswer($try),
                self::readInstant($try, 'at'),
                null === $certainty ? null : (Certainty::tryFrom($certainty) ?? throw InvalidDocument::at($try->path().'.certainty', 'is 1, 2 or 3')),
            );
        }

        $manual = null;

        if ($fields->has('manual')) {
            $mark = $fields->child('manual');
            $manual = new ManualMark($mark->decimal('mark'), $mark->string('marker'), self::readInstant($mark, 'at'), $mark->optionalString('comment'));
        }

        return new AttemptItem(
            $fields->string('question'),
            $fields->int('version'),
            $fields->decimal('points'),
            $fields->nullableString('stimulus'),
            $fields->nullableInt('stimulus_version'),
            $tries,
            $manual,
        );
    }

    private static function readAnswer(Fields $try): Answer
    {
        if (!$try->has('answer')) {
            throw InvalidDocument::at($try->path().'.answer', 'is missing');
        }

        $value = $try->rawAnswer();

        return new Answer($value);
    }

    private static function instant(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }

    private static function readInstant(Fields $fields, string $key): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $fields->string($key));

        if (false === $instant) {
            throw InvalidDocument::at($fields->path().'.'.$key, 'is not an instant written as Y-m-d\TH:i:sP');
        }

        return $instant;
    }
}
