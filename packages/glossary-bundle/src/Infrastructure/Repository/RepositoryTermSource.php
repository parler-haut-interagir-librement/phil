<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Repository;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermSourceInterface;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * The entries of the terms the repository keeps. The glossary keeps them, compiled, in its cache pool; this source
 * remembers nothing of its own.
 */
final readonly class RepositoryTermSource implements TermSourceInterface
{
    public function __construct(
        private TermRepositoryInterface $repository,
    ) {
    }

    #[Override]
    public function entries(GlossaryScope $scope): array
    {
        return array_map(static fn (Term $term): GlossaryEntry => $term->entry(), $this->repository->inScope($scope));
    }

    #[Override]
    public function invalidate(GlossaryScope $scope): void
    {
    }
}
