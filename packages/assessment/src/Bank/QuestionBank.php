<?php

declare(strict_types=1);

namespace Phil\Assessment\Bank;

use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Format\QuestionFormat;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;

/**
 * The versioned bank: a new question is its version 1; a corrected one becomes the next version of the same
 * identifier, of the same type, and the versions before it stay for the attempts that showed them. Saving a question
 * that does not differ from its latest version adds nothing, so that importing the same file twice changes nothing.
 */
final readonly class QuestionBank
{
    public function __construct(
        private QuestionRepository $repository,
    ) {
    }

    /**
     * Adds the question as its first version, or as the next one of the question already there.
     *
     * @return Question the version kept, with its number
     *
     * @throws InvalidQuestion when the question already there is of another type
     */
    public function save(Question $question): Question
    {
        $latest = $this->repository->latest($question->id);

        if (!$latest instanceof Question) {
            $first = $question->withVersion(1);
            $this->repository->add($first);

            return $first;
        }

        if ($latest->type() !== $question->type()) {
            throw InvalidQuestion::because(\sprintf('The question "%s" is of the type "%s": a question of another type is another question.', $question->id, $latest->type()->value));
        }

        if ($this->same($latest, $question)) {
            return $latest;
        }

        $next = $question->withVersion($latest->version + 1);
        $this->repository->add($next);

        return $next;
    }

    /**
     * Adds the stimulus as its first version, or as the next one of the stimulus already there.
     */
    public function saveStimulus(Stimulus $stimulus): Stimulus
    {
        $latest = $this->repository->latestStimulus($stimulus->id);

        if ($latest instanceof Stimulus && $latest->title === $stimulus->title && $latest->text === $stimulus->text) {
            return $latest;
        }

        $next = $stimulus->withVersion($latest instanceof Stimulus ? $latest->version + 1 : 1);
        $this->repository->addStimulus($next);

        return $next;
    }

    /**
     * Whether a question already exists, whatever its version.
     */
    public function exists(string $id): bool
    {
        return $this->repository->latest($id) instanceof Question;
    }

    private function same(Question $a, Question $b): bool
    {
        $first = QuestionFormat::toArray($a);
        $second = QuestionFormat::toArray($b);
        unset($first['version'], $second['version']);

        return $first === $second;
    }
}
