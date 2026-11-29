<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\MentoringBundle\Domain\Contract\ProgramRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Program;

/**
 * The programs with Doctrine. Removing one removes its profiles, mentorships, meetings and notes by the database's
 * cascade.
 */
final readonly class DoctrineProgramRepository implements ProgramRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?Program
    {
        return $this->entityManager->find(Program::class, $id);
    }

    #[Override]
    public function save(Program $program): void
    {
        $this->entityManager->persist($program);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Program $program): void
    {
        $this->entityManager->remove($program);
        $this->entityManager->flush();
    }
}
