<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Domain\Repository;

use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Question\Question;

/**
 * The versioned bank, with what its administration lists: the latest version of each question and every version of
 * one.
 */
interface QuestionBankRepository extends QuestionRepository
{
    /**
     * The latest version of each question, by identifier.
     *
     * @return list<Question>
     */
    public function latestOfEach(int $limit = 200, int $offset = 0): array;

    /**
     * Every version of a question, the latest first.
     *
     * @return list<Question>
     */
    public function versions(string $id): array;
}
