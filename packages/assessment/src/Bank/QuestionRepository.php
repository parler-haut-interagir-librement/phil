<?php

declare(strict_types=1);

namespace Phil\Assessment\Bank;

use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;

/**
 * Where the versions of the questions and of the stimuli are kept. A version once added never changes: a storage
 * refuses a second one with the same identifier and number.
 */
interface QuestionRepository
{
    public function latest(string $id): ?Question;

    public function find(string $id, int $version): ?Question;

    public function add(Question $question): void;

    public function latestStimulus(string $id): ?Stimulus;

    public function findStimulus(string $id, int $version): ?Stimulus;

    public function addStimulus(Stimulus $stimulus): void;
}
