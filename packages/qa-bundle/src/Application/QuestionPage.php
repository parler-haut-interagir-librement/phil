<?php

declare(strict_types=1);

namespace Phil\QaBundle\Application;

use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;

/**
 * The page of a question: the question, its accepted answer apart, and the other answers in the order asked for.
 */
final readonly class QuestionPage
{
    /**
     * @param list<Answer> $answers the answers but the accepted one, in order
     */
    public function __construct(
        public Question $question,
        public ?Answer $accepted,
        public array $answers,
    ) {
    }

    /**
     * Every answer, the accepted one first.
     *
     * @return list<Answer>
     */
    public function all(): array
    {
        return $this->accepted instanceof Answer ? [$this->accepted, ...$this->answers] : $this->answers;
    }

    /**
     * The identifiers of the question and of every answer, to ask which ones a member voted for.
     *
     * @return list<string>
     */
    public function postIds(): array
    {
        return [$this->question->id(), ...array_map(static fn (Answer $answer): string => $answer->id(), $this->all())];
    }
}
