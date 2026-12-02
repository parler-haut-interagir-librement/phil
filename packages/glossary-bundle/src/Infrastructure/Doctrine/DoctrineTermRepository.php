<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * The terms in their Doctrine table. Saving or removing a term flushes it at once.
 */
final readonly class DoctrineTermRepository implements TermRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function inScope(GlossaryScope $scope): array
    {
        /** @var list<Term> */
        return $this->entityManager->getRepository(Term::class)->findBy(['glossary' => $scope->glossary, 'locale' => $scope->locale], ['slug' => 'ASC'], self::MAX_TERMS);
    }

    #[Override]
    public function find(GlossaryScope $scope, string $slug): ?Term
    {
        return $this->entityManager->getRepository(Term::class)->findOneBy(['glossary' => $scope->glossary, 'locale' => $scope->locale, 'slug' => $slug]);
    }

    #[Override]
    public function save(Term $term): void
    {
        $this->entityManager->persist($term);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Term $term): void
    {
        $this->entityManager->remove($term);
        $this->entityManager->flush();
    }
}
