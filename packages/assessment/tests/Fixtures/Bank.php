<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Fixtures;

use Phil\Assessment\Bank\InMemoryQuestionRepository;

/**
 * A bank holding every sample question and the stimulus.
 */
final class Bank
{
    private function __construct()
    {
    }

    public static function filled(): InMemoryQuestionRepository
    {
        $repository = new InMemoryQuestionRepository();

        foreach (Samples::all() as $question) {
            $repository->add($question);
        }

        $repository->addStimulus(Samples::stimulus());

        return $repository;
    }
}
