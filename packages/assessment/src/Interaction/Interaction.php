<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Phil\Assessment\Exception\InvalidAnswer;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\Assessment\Score\Credit;

/**
 * What a question asks and how it marks the answer: its type, its options and its expected answers. Each interaction
 * reads an answer from what a form or a document sends, marks it deterministically with the steps that explain the
 * mark, and splits what a screen may show before the answer is sent from the solution shown after.
 */
interface Interaction
{
    public function type(): QuestionType;

    public function partialCredit(): PartialCredit;

    /**
     * Reads an answer from what a form or a document sent.
     *
     * @throws InvalidAnswer when it is not an answer of this question
     */
    public function answer(mixed $input): Answer;

    /**
     * Marks an answer this interaction read: a share of the points with its explanation, or pending for a person.
     */
    public function score(Answer $answer): Credit;

    /**
     * What a screen shows before the answer is sent: the options, never the expected answers. The order of the items
     * to put in order and of the targets to match follows the seed — `Attempt::seedFor()`, the attempt's identifier
     * with the question's —, the same on every page of the attempt.
     *
     * @return array<string, mixed>
     */
    public function presentation(string $seed): array;

    /**
     * The expected answers, shown once the answer is final.
     *
     * @return array<string, mixed>
     */
    public function solution(): array;

    /**
     * The fields of the exchange format, besides `type`.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
