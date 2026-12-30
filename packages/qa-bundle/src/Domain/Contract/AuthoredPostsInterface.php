<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Contract;

use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;

/**
 * Every question and answer of one author, in every section, for their access requests. A port of its own, so that an
 * application's `QuestionRepositoryInterface` written before it still works.
 */
interface AuthoredPostsInterface
{
    /**
     * @return list<Question> the oldest first
     */
    public function questionsBy(string $author): array;

    /**
     * @return list<Answer> the oldest first
     */
    public function answersBy(string $author): array;
}
