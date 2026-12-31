<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use UnitEnum;

/**
 * A store that keeps what was saved, as a database does: what it hands out and what it takes in are copies, so a change
 * that is not saved is lost. It records each call with its arguments.
 */
final class DetachedRepository implements ForumRepositoryInterface
{
    /** @var list<array{string, list<mixed>}> */
    private array $calls = [];

    public function __construct(private readonly ForumRepositoryInterface $inner)
    {
    }

    /**
     * The calls made, in order, each with the method and its arguments.
     *
     * @return list<array{string, list<mixed>}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    /**
     * The names of the methods called, in order.
     *
     * @phpstan-impure
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn (array $call): string => $call[0], $this->calls);
    }

    /**
     * The threads given to save(), as they were then.
     *
     * @phpstan-impure
     *
     * @return list<Thread>
     */
    public function savedThreads(): array
    {
        $threads = [];

        foreach ($this->argumentsOf('save') as $arguments) {
            if ($arguments[0] instanceof Thread) {
                $threads[] = $arguments[0];
            }
        }

        return $threads;
    }

    /**
     * Forgets the calls made so far.
     */
    public function forget(): void
    {
        $this->calls = [];
    }

    /**
     * The arguments of the calls of a method, in order.
     *
     * @return list<list<mixed>>
     */
    public function argumentsOf(string $method): array
    {
        $arguments = [];

        foreach ($this->calls as [$name, $args]) {
            if ($name === $method) {
                $arguments[] = $args;
            }
        }

        return $arguments;
    }

    #[Override]
    public function findForum(string $key): ?Forum
    {
        $this->record('findForum', \func_get_args());

        return $this->one($this->inner->findForum($key));
    }

    #[Override]
    public function saveForum(Forum $forum): void
    {
        $this->record('saveForum', \func_get_args());

        $this->inner->saveForum($this->copy($forum));
    }

    #[Override]
    public function removeForum(Forum $forum): void
    {
        $this->record('removeForum', \func_get_args());

        $this->inner->removeForum($this->copy($forum));
    }

    /**
     * @return list<Forum>
     */
    #[Override]
    public function childrenOf(?string $parent, int $limit): array
    {
        $this->record('childrenOf', \func_get_args());

        return $this->many($this->inner->childrenOf($parent, $limit));
    }

    /**
     * @return list<Forum>
     */
    #[Override]
    public function archivingForums(?string $afterKey, int $limit): array
    {
        $this->record('archivingForums', \func_get_args());

        return $this->many($this->inner->archivingForums($afterKey, $limit));
    }

    #[Override]
    public function countThreadsIn(string $forum): int
    {
        $this->record('countThreadsIn', \func_get_args());

        return $this->inner->countThreadsIn($forum);
    }

    #[Override]
    public function find(string $id): ?Thread
    {
        $this->record('find', \func_get_args());

        return $this->one($this->inner->find($id));
    }

    #[Override]
    public function save(Thread $thread): void
    {
        $this->record('save', \func_get_args());

        $this->inner->save($this->copy($thread));
    }

    #[Override]
    public function remove(Thread $thread): void
    {
        $this->record('remove', \func_get_args());

        $this->inner->remove($this->copy($thread));
    }

    /**
     * @return list<Thread>
     */
    #[Override]
    public function list(string $forum, ThreadSort $sort, bool $withHidden, bool $withArchived, int $limit, int $offset): array
    {
        $this->record('list', \func_get_args());

        return $this->many($this->inner->list($forum, $sort, $withHidden, $withArchived, $limit, $offset));
    }

    /**
     * @return list<Thread>
     */
    #[Override]
    public function dueTimers(DateTimeImmutable $now, int $limit): array
    {
        $this->record('dueTimers', \func_get_args());

        return $this->many($this->inner->dueTimers($now, $limit));
    }

    /**
     * @return list<Thread>
     */
    #[Override]
    public function mergedWithText(int $limit): array
    {
        $this->record('mergedWithText', \func_get_args());

        return $this->many($this->inner->mergedWithText($limit));
    }

    /**
     * @return list<Thread>
     */
    #[Override]
    public function inactive(string $forum, DateTimeImmutable $before, int $limit): array
    {
        $this->record('inactive', \func_get_args());

        return $this->many($this->inner->inactive($forum, $before, $limit));
    }

    /**
     * @return list<Thread>
     */
    #[Override]
    public function staleKeys(int $limit): array
    {
        $this->record('staleKeys', \func_get_args());

        return $this->many($this->inner->staleKeys($limit));
    }

    #[Override]
    public function countThreadsSince(string $author, DateTimeImmutable $since): int
    {
        $this->record('countThreadsSince', \func_get_args());

        return $this->inner->countThreadsSince($author, $since);
    }

    #[Override]
    public function retarget(string $fromThreadId, string $toThreadId): int
    {
        $this->record('retarget', \func_get_args());

        return $this->inner->retarget($fromThreadId, $toThreadId);
    }

    #[Override]
    public function findPost(string $id): ?Post
    {
        $this->record('findPost', \func_get_args());

        return $this->one($this->inner->findPost($id));
    }

    #[Override]
    public function savePost(Post $post): void
    {
        $this->record('savePost', \func_get_args());

        $this->inner->savePost($this->copy($post));
    }

    #[Override]
    public function removePost(Post $post, bool $keepVotes = false): void
    {
        $this->record('removePost', \func_get_args());

        $this->inner->removePost($this->copy($post), $keepVotes);
    }

    /**
     * @return list<Post>
     */
    #[Override]
    public function postsIn(string $threadId, bool $withHidden, int $limit, int $offset, bool $newestFirst = false): array
    {
        $this->record('postsIn', \func_get_args());

        return $this->many($this->inner->postsIn($threadId, $withHidden, $limit, $offset, $newestFirst));
    }

    #[Override]
    public function countReplies(string $threadId): int
    {
        $this->record('countReplies', \func_get_args());

        return $this->inner->countReplies($threadId);
    }

    #[Override]
    public function latestReplyAt(string $threadId): ?DateTimeImmutable
    {
        $this->record('latestReplyAt', \func_get_args());

        return $this->inner->latestReplyAt($threadId);
    }

    #[Override]
    public function lastReplyBy(string $threadId, string $author): ?DateTimeImmutable
    {
        $this->record('lastReplyBy', \func_get_args());

        return $this->inner->lastReplyBy($threadId, $author);
    }

    #[Override]
    public function countRepliesSince(string $author, DateTimeImmutable $since): int
    {
        $this->record('countRepliesSince', \func_get_args());

        return $this->inner->countRepliesSince($author, $since);
    }

    #[Override]
    public function countRepliesAfter(string $threadId, DateTimeImmutable $after): int
    {
        $this->record('countRepliesAfter', \func_get_args());

        return $this->inner->countRepliesAfter($threadId, $after);
    }

    #[Override]
    public function firstReplyAfter(string $threadId, DateTimeImmutable $after): ?Post
    {
        $this->record('firstReplyAfter', \func_get_args());

        return $this->one($this->inner->firstReplyAfter($threadId, $after));
    }

    #[Override]
    public function moveAll(string $fromThreadId, string $toThreadId): void
    {
        $this->record('moveAll', \func_get_args());

        $this->inner->moveAll($fromThreadId, $toThreadId);
    }

    #[Override]
    public function vote(string $subjectId, string $voter): ?Vote
    {
        $this->record('vote', \func_get_args());

        return $this->one($this->inner->vote($subjectId, $voter));
    }

    #[Override]
    public function saveVote(Vote $vote): void
    {
        $this->record('saveVote', \func_get_args());

        $this->inner->saveVote($this->copy($vote));
    }

    /**
     * @param list<Vote> $votes
     */
    #[Override]
    public function removeVotes(array $votes): void
    {
        $this->record('removeVotes', \func_get_args());

        $this->inner->removeVotes($votes);
    }

    #[Override]
    public function countVotes(string $subjectId): int
    {
        $this->record('countVotes', \func_get_args());

        return $this->inner->countVotes($subjectId);
    }

    /**
     * @param list<string> $subjectIds
     */
    #[Override]
    public function moveVotes(array $subjectIds, string $toThreadId): void
    {
        $this->record('moveVotes', \func_get_args());

        $this->inner->moveVotes($subjectIds, $toThreadId);
    }

    /**
     * @return list<Vote>
     */
    #[Override]
    public function votesBy(string $voter, int $limit): array
    {
        $this->record('votesBy', \func_get_args());

        return $this->many($this->inner->votesBy($voter, $limit));
    }

    /**
     * @param list<string> $subjectIds
     *
     * @return list<string>
     */
    #[Override]
    public function votedAmong(string $voter, array $subjectIds): array
    {
        $this->record('votedAmong', \func_get_args());

        return $this->inner->votedAmong($voter, $subjectIds);
    }

    #[Override]
    public function readMark(string $threadId, string $member): ?ReadMark
    {
        $this->record('readMark', \func_get_args());

        return $this->one($this->inner->readMark($threadId, $member));
    }

    #[Override]
    public function saveReadMark(ReadMark $mark): void
    {
        $this->record('saveReadMark', \func_get_args());

        $this->inner->saveReadMark($this->copy($mark));
    }

    /**
     * @param list<string> $threadIds
     *
     * @return array<string, DateTimeImmutable>
     */
    #[Override]
    public function readMarksAmong(string $member, array $threadIds): array
    {
        $this->record('readMarksAmong', \func_get_args());

        return $this->inner->readMarksAmong($member, $threadIds);
    }

    #[Override]
    public function removeReadMarksOf(string $member): int
    {
        $this->record('removeReadMarksOf', \func_get_args());

        return $this->inner->removeReadMarksOf($member);
    }

    #[Override]
    public function revise(Post|Thread $post, Closure $change): void
    {
        $this->calls[] = ['revise', [$this->copy($post)]];

        $this->inner->revise($post, $change);

        if ($post instanceof Post) {
            $this->inner->savePost($this->copy($post));
        } else {
            $this->inner->save($this->copy($post));
        }
    }

    #[Override]
    public function isAnswered(Post|Thread $post): bool
    {
        $this->record('isAnswered', \func_get_args());

        return $this->inner->isAnswered($post);
    }

    #[Override]
    public function formerTexts(Post|Thread $post, int $limit): array
    {
        $this->record('formerTexts', \func_get_args());

        return $this->inner->formerTexts($post, $limit);
    }

    #[Override]
    public function moveFormerTexts(Post|Thread $from, Post|Thread $to): void
    {
        $this->record('moveFormerTexts', \func_get_args());

        $this->inner->moveFormerTexts($from, $to);

        // A flush writes what is managed only: the number of a post never saved is not kept.
        if ($to instanceof Post && $this->inner->findPost($to->id()) instanceof Post) {
            $this->inner->savePost($this->copy($to));
        } elseif ($to instanceof Thread && $this->inner->find($to->id()) instanceof Thread) {
            $this->inner->save($this->copy($to));
        }
    }

    #[Override]
    public function writtenBy(string $author): array
    {
        $this->record('writtenBy', \func_get_args());

        return $this->inner->writtenBy($author);
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        $this->record('reassign', \func_get_args());

        return $this->inner->reassign($author, $replacement);
    }

    /**
     * @param list<mixed> $arguments
     */
    private function record(string $method, array $arguments): void
    {
        $this->calls[] = [$method, array_map(static fn (mixed $argument): mixed => \is_object($argument) && !$argument instanceof UnitEnum ? clone $argument : $argument, $arguments)];
    }

    /**
     * @template T of object
     *
     * @param T $value
     *
     * @return T
     */
    private function copy(object $value): object
    {
        return clone $value;
    }

    /**
     * @template T of object
     *
     * @param T|null $value
     *
     * @return T|null
     */
    private function one(?object $value): ?object
    {
        return null === $value ? null : clone $value;
    }

    /**
     * @template T of object
     *
     * @param list<T> $values
     *
     * @return list<T>
     */
    private function many(array $values): array
    {
        $copies = [];

        foreach ($values as $value) {
            $copies[] = clone $value;
        }

        return $copies;
    }
}
