<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Phil\FollowBundle\Domain\Status\FollowLevel;

/**
 * Everything that joins two members, whoever they are, read a page at a time after the last key read: a row removed
 * meanwhile skips no other.
 */
final readonly class DbalMemberLinks
{
    /**
     * @param positive-int $pageSize
     */
    public function __construct(
        private Connection $connection,
        private int $pageSize = 500,
    ) {
    }

    /**
     * The members who follow another one; ignoring them is no follow.
     *
     * @return iterable<array{string, string}> the follower, then the member followed
     */
    public function follows(string $memberType): iterable
    {
        yield from $this->pairs($this->connection->createQueryBuilder()
            ->from(FollowTables::FOLLOWS)
            ->where('subject_type = :type', 'level <> :ignoring')
            ->setParameter('type', $memberType)
            ->setParameter('ignoring', FollowLevel::Ignoring->value), 'member', 'subject_id');
    }

    /**
     * @return iterable<array{string, string}> the two members of each mutual relationship
     */
    public function mutuals(): iterable
    {
        yield from $this->pairs($this->connection->createQueryBuilder()->from(FollowTables::MUTUALS), 'first_member', 'second_member');
    }

    /**
     * The requests to follow another member, or to be in a mutual relationship with them, that still wait.
     *
     * @return iterable<array{string, string, string}> the identifier of the request, its requester, the member asked
     */
    public function requests(string $memberType): iterable
    {
        $after = null;

        do {
            $query = $this->connection->createQueryBuilder()
                ->select('id', 'requester', 'subject_id')
                ->from(FollowTables::REQUESTS)
                ->where('subject_type = :type')
                ->setParameter('type', $memberType)
                ->orderBy('id')
                ->setMaxResults($this->pageSize);

            if (null !== $after) {
                $query->andWhere('id > :after')->setParameter('after', $after);
            }

            $rows = $query->fetchAllAssociative();

            foreach ($rows as $values) {
                $row = new Row($values, $this->connection);
                $after = $row->string('id');

                yield [$after, $row->string('requester'), $row->string('subject_id')];
            }
        } while (\count($rows) === $this->pageSize);
    }

    /**
     * @return iterable<array{string, string}>
     */
    private function pairs(QueryBuilder $base, string $first, string $second): iterable
    {
        $base->select($first, $second)->orderBy($first)->addOrderBy($second)->setMaxResults($this->pageSize);
        $query = $base;

        do {
            $rows = $query->fetchAllAssociative();

            foreach ($rows as $values) {
                $row = new Row($values, $this->connection);
                $pair = [$row->string($first), $row->string($second)];

                yield $pair;

                $query = (clone $base)
                    ->andWhere(\sprintf('(%1$s > :first OR (%1$s = :first AND %2$s > :second))', $first, $second))
                    ->setParameter('first', $pair[0])
                    ->setParameter('second', $pair[1]);
            }
        } while (\count($rows) === $this->pageSize);
    }
}
