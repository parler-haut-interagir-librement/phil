<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;

/**
 * The forums in Doctrine: each write is flushed before the method returns, the listings sort in SQL on the indexed
 * columns, and the moves of a merge or a split are bulk updates. A member is compared with the length of the
 * identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineForumRepository implements ForumRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Versions $versions,
        private VersionStore $store,
    ) {
    }

    #[Override]
    public function findForum(string $key): ?Forum
    {
        return $this->entityManager->find(Forum::class, $key);
    }

    #[Override]
    public function saveForum(Forum $forum): void
    {
        $this->entityManager->persist($forum);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeForum(Forum $forum): void
    {
        $this->entityManager->remove($forum);
        $this->entityManager->flush();
    }

    #[Override]
    public function childrenOf(?string $parent, int $limit): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('f')->from(Forum::class, 'f');

        if (null === $parent) {
            $query->where('f.parent IS NULL');
        } else {
            $query->where('f.parent = :parent')->setParameter('parent', $parent);
        }

        /** @var list<Forum> */
        return $query->orderBy('f.title')->addOrderBy('f.key')->setMaxResults($limit)->getQuery()->getResult();
    }

    #[Override]
    public function archivingForums(?string $afterKey, int $limit): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('f')->from(Forum::class, 'f')->where('f.archiveAfterDays IS NOT NULL');

        if (null !== $afterKey) {
            $query->andWhere('f.key > :after')->setParameter('after', $afterKey);
        }

        /** @var list<Forum> */
        return $query->orderBy('f.key')->setMaxResults($limit)->getQuery()->getResult();
    }

    #[Override]
    public function countThreadsIn(string $forum): int
    {
        return $this->count(Thread::class, 't.id', 't.forum = :forum', ['forum' => $forum]);
    }

    #[Override]
    public function find(string $id): ?Thread
    {
        return $this->entityManager->find(Thread::class, $id);
    }

    #[Override]
    public function save(Thread $thread): void
    {
        $this->entityManager->persist($thread);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Thread $thread): void
    {
        $this->entityManager->wrapInTransaction(function () use ($thread): void {
            $this->store->delete(Thread::class, [$thread->id()]);
            $this->store->delete(Post::class, $this->ids(Post::class, 'threadId', $thread->id()));
            $this->deleteWhere(Vote::class, 'threadId', $thread->id());
            $this->deleteWhere(Post::class, 'threadId', $thread->id());
            $this->deleteWhere(ReadMark::class, 'threadId', $thread->id());
            $this->entityManager->remove($thread);
        });
    }

    #[Override]
    public function list(string $forum, ThreadSort $sort, bool $withHidden, bool $withArchived, int $limit, int $offset): array
    {
        $query = $this->threads()
            ->where('t.forum = :forum')
            ->andWhere('t.mergedInto IS NULL')
            ->setParameter('forum', $forum);

        if (!$withHidden) {
            $query->andWhere('t.visibility = :visible')->setParameter('visible', Visibility::Visible->value);
        }

        if (!$withArchived) {
            $query->andWhere('t.archivedAt IS NULL');
        }

        $query->orderBy('t.pinned', 'DESC');
        $column = match ($sort) {
            ThreadSort::Latest => 't.lastActivityAt',
            ThreadSort::New => null,
            ThreadSort::Top => 't.upvotes',
            ThreadSort::Hot => 't.hotKey',
        };

        if (null !== $column) {
            $query->addOrderBy($column, 'DESC');
        }

        /** @var list<Thread> */
        return $query
            ->addOrderBy('t.createdAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function dueTimers(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<Thread> */
        return $this->threads()
            ->where('t.timerAt <= :now')
            ->setParameter('now', $now, 'datetime_utc_immutable')
            ->orderBy('t.timerAt')
            ->addOrderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function mergedWithText(int $limit): array
    {
        /** @var list<Thread> */
        return $this->threads()
            ->where('t.mergedInto IS NOT NULL')
            ->andWhere("t.title <> '' OR t.link IS NOT NULL OR t.body IS NOT NULL")
            ->orderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function inactive(string $forum, DateTimeImmutable $before, int $limit): array
    {
        /** @var list<Thread> */
        return $this->threads()
            ->where('t.forum = :forum')
            ->andWhere('t.archivedAt IS NULL')
            ->andWhere('t.mergedInto IS NULL')
            ->andWhere('t.lastActivityAt < :before')
            ->setParameter('forum', $forum)
            ->setParameter('before', $before, 'datetime_utc_immutable')
            ->orderBy('t.lastActivityAt')
            ->addOrderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        /** @var list<Thread> */
        return $this->threads()
            ->where('t.keyRefreshedAt < t.keyRefreshUntil')
            ->orderBy('t.keyRefreshedAt')
            ->addOrderBy('t.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countThreadsSince(string $author, DateTimeImmutable $since): int
    {
        return $this->count(Thread::class, 't.id', 't.author = :author AND LENGTH(t.author) = LENGTH(:author) AND t.createdAt >= :since', ['author' => $author, 'since' => $since]);
    }

    #[Override]
    public function retarget(string $fromThreadId, string $toThreadId): int
    {
        return $this->update(Thread::class, 'mergedInto', $fromThreadId, $toThreadId);
    }

    #[Override]
    public function findPost(string $id): ?Post
    {
        return $this->entityManager->find(Post::class, $id);
    }

    #[Override]
    public function savePost(Post $post): void
    {
        $this->entityManager->persist($post);
        $this->entityManager->flush();
    }

    #[Override]
    public function removePost(Post $post, bool $keepVotes = false): void
    {
        $this->entityManager->wrapInTransaction(function () use ($post, $keepVotes): void {
            if (!$keepVotes) {
                $this->deleteWhere(Vote::class, 'subjectId', $post->id());
            }

            $this->store->delete(Post::class, [$post->id()]);
            $this->entityManager->remove($post);
        });
    }

    #[Override]
    public function postsIn(string $threadId, bool $withHidden, int $limit, int $offset, bool $newestFirst = false): array
    {
        $direction = $newestFirst ? 'DESC' : 'ASC';

        /** @var list<Post> */
        return $this->replies($threadId, $withHidden)
            ->orderBy('p.createdAt', $direction)
            ->addOrderBy('p.id', $direction)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countReplies(string $threadId): int
    {
        return (int) $this->replies($threadId, false)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function latestReplyAt(string $threadId): ?DateTimeImmutable
    {
        return $this->latest($this->replies($threadId, false));
    }

    #[Override]
    public function lastReplyBy(string $threadId, string $author): ?DateTimeImmutable
    {
        return $this->latest($this->replies($threadId, true)->andWhere('p.author = :author AND LENGTH(p.author) = LENGTH(:author)')->setParameter('author', $author));
    }

    #[Override]
    public function countRepliesSince(string $author, DateTimeImmutable $since): int
    {
        return $this->count(Post::class, 't.id', 't.author = :author AND LENGTH(t.author) = LENGTH(:author) AND t.createdAt >= :since', ['author' => $author, 'since' => $since]);
    }

    #[Override]
    public function countRepliesAfter(string $threadId, DateTimeImmutable $after): int
    {
        return (int) $this->replies($threadId, false)
            ->select('COUNT(p.id)')
            ->andWhere('p.createdAt > :after')
            ->setParameter('after', $after, 'datetime_utc_immutable')
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Override]
    public function firstReplyAfter(string $threadId, DateTimeImmutable $after): ?Post
    {
        /** @var ?Post */
        return $this->replies($threadId, false)
            ->andWhere('p.createdAt > :after')
            ->setParameter('after', $after, 'datetime_utc_immutable')
            ->orderBy('p.createdAt')
            ->addOrderBy('p.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    #[Override]
    public function moveAll(string $fromThreadId, string $toThreadId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($fromThreadId, $toThreadId): void {
            $this->entityManager->flush();
            $this->update(Post::class, 'threadId', $fromThreadId, $toThreadId);
            $this->update(Vote::class, 'threadId', $fromThreadId, $toThreadId);
            $this->refreshLoaded(Post::class);
            $this->refreshLoaded(Vote::class);
        });
    }

    #[Override]
    public function vote(string $subjectId, string $voter): ?Vote
    {
        $vote = $this->entityManager->find(Vote::class, ['subjectId' => $subjectId, 'voter' => $voter]);

        return $vote?->voter() === $voter ? $vote : null;
    }

    #[Override]
    public function saveVote(Vote $vote): void
    {
        $this->entityManager->persist($vote);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeVotes(array $votes): void
    {
        foreach ($votes as $vote) {
            $this->entityManager->remove($vote);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function countVotes(string $subjectId): int
    {
        return $this->count(Vote::class, 't.voter', 't.subjectId = :subject', ['subject' => $subjectId]);
    }

    #[Override]
    public function moveVotes(array $subjectIds, string $toThreadId): void
    {
        if ([] === $subjectIds) {
            return;
        }

        $this->entityManager->flush();
        $this->entityManager->createQueryBuilder()
            ->update(Vote::class, 'v')
            ->set('v.threadId', ':to')
            ->where('v.subjectId IN (:subjects)')
            ->setParameter('to', $toThreadId)
            ->setParameter('subjects', $subjectIds)
            ->getQuery()
            ->execute();
        $this->refreshLoaded(Vote::class);
    }

    #[Override]
    public function votesBy(string $voter, int $limit): array
    {
        /** @var list<Vote> */
        return $this->entityManager->createQueryBuilder()
            ->select('v')
            ->from(Vote::class, 'v')
            ->where('v.voter = :voter AND LENGTH(v.voter) = LENGTH(:voter)')
            ->setParameter('voter', $voter)
            ->orderBy('v.createdAt')
            ->addOrderBy('v.subjectId')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function votedAmong(string $voter, array $subjectIds): array
    {
        if ([] === $subjectIds) {
            return [];
        }

        /** @var list<string> $voted */
        $voted = $this->entityManager->createQueryBuilder()
            ->select('v.subjectId')
            ->from(Vote::class, 'v')
            ->where('v.voter = :voter AND LENGTH(v.voter) = LENGTH(:voter)')
            ->andWhere('v.subjectId IN (:subjects)')
            ->setParameter('voter', $voter)
            ->setParameter('subjects', $subjectIds)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_intersect($subjectIds, $voted));
    }

    #[Override]
    public function readMark(string $threadId, string $member): ?ReadMark
    {
        $mark = $this->entityManager->find(ReadMark::class, ['threadId' => $threadId, 'member' => $member]);

        return $mark?->member() === $member ? $mark : null;
    }

    #[Override]
    public function saveReadMark(ReadMark $mark): void
    {
        $this->entityManager->persist($mark);
        $this->entityManager->flush();
    }

    #[Override]
    public function readMarksAmong(string $member, array $threadIds): array
    {
        if ([] === $threadIds) {
            return [];
        }

        /** @var list<ReadMark> $found */
        $found = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(ReadMark::class, 'm')
            ->where('m.member = :member AND LENGTH(m.member) = LENGTH(:member)')
            ->andWhere('m.threadId IN (:threads)')
            ->setParameter('member', $member)
            ->setParameter('threads', $threadIds)
            ->getQuery()
            ->getResult();
        $marks = [];

        foreach ($found as $mark) {
            $marks[$mark->threadId()] = $mark->readAt();
        }

        return $marks;
    }

    #[Override]
    public function removeReadMarksOf(string $member): int
    {
        return $this->deleteWhere(ReadMark::class, 'member', $member);
    }

    #[Override]
    public function revise(Post|Thread $post, Closure $change): void
    {
        try {
            $this->versions->revise($post, $change);
        } catch (EntityNotFoundException) {
            throw $post instanceof Post ? PostNotFound::of($post->id()) : ThreadNotFound::of($post->id());
        }
    }

    #[Override]
    public function isAnswered(Post|Thread $post): bool
    {
        $where = 't.threadId = :thread AND NOT (t.author = :author AND LENGTH(t.author) = LENGTH(:author))';
        $parameters = ['thread' => $post instanceof Post ? $post->threadId() : $post->id(), 'author' => $post->author()];

        if ($post instanceof Post) {
            $where .= ' AND t.parentId = :parent';
            $parameters['parent'] = $post->id();
        }

        return $this->count(Post::class, 't.id', $where, $parameters) > 0;
    }

    #[Override]
    public function formerTexts(Post|Thread $post, int $limit): array
    {
        return array_map(FormerText::of(...), $this->versions->list($post, max(1, $limit)));
    }

    #[Override]
    public function moveFormerTexts(Post|Thread $from, Post|Thread $to): void
    {
        $this->versions->move($from, $to);
    }

    #[Override]
    public function writtenBy(string $author): array
    {
        $written = [];

        foreach ([Thread::class, Post::class] as $class) {
            /** @var list<Post|Thread> $posts */
            $posts = $this->entityManager->createQueryBuilder()
                ->select('x')
                ->from($class, 'x')
                ->where('x.author = :author AND LENGTH(x.author) = LENGTH(:author)')
                ->setParameter('author', $author)
                ->orderBy('x.createdAt')
                ->addOrderBy('x.id')
                ->getQuery()
                ->getResult();
            $versions = $this->store->of($class, array_map(static fn (Post|Thread $post): string => $post->id(), $posts));

            foreach ($posts as $post) {
                $written[] = [$post, array_map(FormerText::of(...), $versions[$post->id()] ?? [])];
            }
        }

        return $written;
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($author, $replacement): int {
            $this->entityManager->flush();

            foreach ([Thread::class, Post::class] as $class) {
                $this->store->delete($class, $this->ids($class, 'author', $author));
                $this->store->reattribute($class, $author, $replacement);
                $this->update($class, 'editedBy', $author, $replacement);
            }

            $changed = $this->update(Thread::class, 'author', $author, $replacement)
                + $this->update(Post::class, 'author', $author, $replacement);
            $this->entityManager->clear();

            return $changed;
        });
    }

    private function threads(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('t')->from(Thread::class, 't');
    }

    private function replies(string $threadId, bool $withHidden): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Post::class, 'p')
            ->where('p.threadId = :thread')
            ->setParameter('thread', $threadId);

        if (!$withHidden) {
            $query->andWhere('p.visibility = :visible')->setParameter('visible', Visibility::Visible->value);
        }

        return $query;
    }

    private function latest(QueryBuilder $query): ?DateTimeImmutable
    {
        /** @var list<Post> $posts */
        $posts = $query->orderBy('p.createdAt', 'DESC')->addOrderBy('p.id', 'DESC')->setMaxResults(1)->getQuery()->getResult();

        return [] === $posts ? null : $posts[0]->createdAt();
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $parameters
     */
    private function count(string $class, string $column, string $where, array $parameters): int
    {
        $query = $this->entityManager->createQueryBuilder()->select(\sprintf('COUNT(%s)', $column))->from($class, 't')->where($where);

        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value, $value instanceof DateTimeImmutable ? 'datetime_utc_immutable' : null);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * Reloads the rows of a class the unit of work holds, after a bulk update changed them behind it.
     *
     * @param class-string $class
     */
    private function refreshLoaded(string $class): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $entity) {
            $this->entityManager->refresh($entity);
        }
    }

    /**
     * @param class-string $class
     *
     * @return list<string>
     */
    private function ids(string $class, string $field, string $value): array
    {
        /** @var list<string> */
        return $this->entityManager->createQueryBuilder()
            ->select('x.id')
            ->from($class, 'x')
            ->where(\sprintf('x.%1$s = :value AND LENGTH(x.%1$s) = LENGTH(:value)', $field))
            ->setParameter('value', $value)
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * @param class-string $class
     */
    private function deleteWhere(string $class, string $field, string $value): int
    {
        $deleted = $this->entityManager->createQueryBuilder()
            ->delete($class, 'x')
            ->where(\sprintf('x.%1$s = :value AND LENGTH(x.%1$s) = LENGTH(:value)', $field))
            ->setParameter('value', $value)
            ->getQuery()
            ->execute();

        return \is_int($deleted) ? $deleted : 0;
    }

    /**
     * @param class-string $class
     */
    private function update(string $class, string $field, string $from, string $to): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update($class, 'x')
            ->set(\sprintf('x.%s', $field), ':to')
            ->where(\sprintf('x.%1$s = :from AND LENGTH(x.%1$s) = LENGTH(:from)', $field))
            ->setParameter('to', $to)
            ->setParameter('from', $from)
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }
}
