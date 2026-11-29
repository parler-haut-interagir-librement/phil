<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Contract;

use Phil\MentoringBundle\Domain\Model\Program;

/**
 * Where the programs are kept. Removing one removes its profiles, mentorships, meetings and notes.
 */
interface ProgramRepositoryInterface
{
    public function get(string $id): ?Program;

    public function save(Program $program): void;

    public function remove(Program $program): void;
}
