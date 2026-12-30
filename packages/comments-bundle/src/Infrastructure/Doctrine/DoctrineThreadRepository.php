<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommentsBundle\Domain\Exception\SuggestionDecided;
use Phil\CommentsBundle\Domain\Model\Thread;
use Phil\CommentsBundle\Domain\Repository\ThreadRepository;
use Phil\CommentsBundle\Domain\Status\SuggestionState;
use Phil\Resource\ResourceReference;

/**
 * The threads in the table `phil_comment_thread`, through the entity manager; each save and removal is flushed, and a
 * decision on a suggestion is kept only while the stored one is pending.
 */
final readonly class DoctrineThreadRepository implements ThreadRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?Thread
    {
        return $this->entityManager->find(Thread::class, $id);
    }

    #[Override]
    public function ofSubject(ResourceReference $subject): array
    {
        return $this->entityManager->getRepository(Thread::class)->findBy(['subject' => $subject->toString()], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function save(Thread $thread): void
    {
        $this->entityManager->persist($thread);
        $this->entityManager->flush();
    }

    /**
     * Claims the decision by an `UPDATE` on the pending state, then flushes the thread read, in one transaction; a decision
     * that comes second is detached from the entity manager, which stays open and holds nothing of it.
     */
    #[Override]
    public function decide(Thread $thread): void
    {
        try {
            $connection = $this->entityManager->getConnection();
            $connection->transactional(function () use ($connection, $thread): void {
                $claimed = $connection->executeStatement(
                    'UPDATE '.Thread::TABLE.' SET suggestion_state = ? WHERE id = ? AND suggestion_state = ?',
                    [$thread->suggestion()?->state->value, $thread->id, SuggestionState::Pending->value],
                );

                if (1 !== (int) $claimed) {
                    throw SuggestionDecided::onThread($thread->id);
                }

                $this->entityManager->flush();
            });
        } catch (SuggestionDecided $suggestionDecided) {
            $this->entityManager->detach($thread);

            throw $suggestionDecided;
        }
    }

    #[Override]
    public function remove(Thread $thread): void
    {
        $this->entityManager->remove($thread);
        $this->entityManager->flush();
    }

    #[Override]
    public function by(ResourceReference $member): array
    {
        // `utf8mb4_bin` ignores final spaces, which PHP does not.
        /** @var list<Thread> */
        return $this->entityManager->createQueryBuilder()
            ->select('x')
            ->from(Thread::class, 'x')
            ->where('x.author = :author AND LENGTH(x.author) = LENGTH(:author)')
            ->setParameter('author', $member->toString())
            ->orderBy('x.createdAt')
            ->addOrderBy('x.id')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function reassign(ResourceReference $member, ResourceReference $standIn): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $standIn): int {
            $this->entityManager->flush();
            $this->rename('resolvedBy', $member, $standIn);
            $changed = $this->rename('author', $member, $standIn);
            $this->entityManager->clear();

            return $changed;
        });
    }

    private function rename(string $field, ResourceReference $member, ResourceReference $standIn): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update(Thread::class, 'x')
            ->set('x.'.$field, ':to')
            ->where(\sprintf('x.%1$s = :from AND LENGTH(x.%1$s) = LENGTH(:from)', $field))
            ->setParameter('to', $standIn->toString())
            ->setParameter('from', $member->toString())
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }
}
