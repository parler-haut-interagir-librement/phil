<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Override;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;

/**
 * The named rules with Doctrine. A change is written `WHERE revision = ?`, through the version column of the entity on
 * a save and by the query of a removal, so that a change made on an older revision changes nothing. After a refused
 * add or save, Doctrine has closed the entity manager: the request ends there, and the next one reads the rule again.
 */
final readonly class DoctrineNamedRuleRepository implements NamedRuleRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $name): ?NamedRule
    {
        return $this->entityManager->find(NamedRule::class, $name);
    }

    #[Override]
    public function add(NamedRule $rule): void
    {
        $first = $rule->revision();

        try {
            $this->entityManager->wrapInTransaction(static function (EntityManagerInterface $entityManager) use ($rule, $first): void {
                $entityManager->persist($rule);
                $entityManager->flush();
                // Doctrine leaves a version column to its default on an insertion, and reads that default back.
                $entityManager->createQuery('UPDATE '.NamedRule::class.' r SET r.revision = :first WHERE r.name = :name')
                    ->setParameter('first', $first)
                    ->setParameter('name', $rule->name)
                    ->execute();
                $entityManager->refresh($rule);
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw StaleRule::concurrent($rule->name, $uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function save(NamedRule $rule): void
    {
        try {
            $this->entityManager->flush();
        } catch (OptimisticLockException $optimisticLockException) {
            throw StaleRule::concurrent($rule->name, $optimisticLockException);
        }
    }

    #[Override]
    public function remove(NamedRule $rule): void
    {
        $removed = $this->entityManager->createQuery('DELETE FROM '.NamedRule::class.' r WHERE r.name = :name AND r.revision = :revision')
            ->setParameter('name', $rule->name)
            ->setParameter('revision', $rule->revision())
            ->execute();

        $this->entityManager->detach($rule);

        if (1 !== $removed) {
            throw StaleRule::concurrent($rule->name);
        }
    }

    #[Override]
    public function page(?string $scope = null, ?string $after = null, int $limit = 100): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(NamedRule::class, 'r')
            ->orderBy('r.name', 'ASC')
            ->setMaxResults(max(1, min($limit, self::MAX_PAGE)));

        if (null !== $scope) {
            $query->andWhere('r.scope = :scope')->setParameter('scope', $scope);
        }

        if (null !== $after) {
            $query->andWhere('r.name > :after')->setParameter('after', $after);
        }

        /** @var list<NamedRule> */
        return $query->getQuery()->getResult();
    }
}
