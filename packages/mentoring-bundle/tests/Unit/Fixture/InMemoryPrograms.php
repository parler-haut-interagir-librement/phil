<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Fixture;

use Override;
use Phil\MentoringBundle\Domain\Contract\ProgramRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Program;

final class InMemoryPrograms implements ProgramRepositoryInterface
{
    /** @var array<string, Program> */
    public array $programs = [];

    #[Override]
    public function get(string $id): ?Program
    {
        return $this->programs[$id] ?? null;
    }

    #[Override]
    public function save(Program $program): void
    {
        $this->programs[$program->id] = $program;
    }

    #[Override]
    public function remove(Program $program): void
    {
        unset($this->programs[$program->id]);
    }
}
