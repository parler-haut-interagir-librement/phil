<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use DateTimeImmutable;
use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Event\ThreadArchived;
use Phil\ForumBundle\Domain\Event\ThreadClosed;
use Phil\ForumBundle\Domain\Event\ThreadDeleted;
use Phil\ForumBundle\Domain\Event\ThreadMoved;
use Phil\ForumBundle\Domain\Event\ThreadOpened;
use Phil\ForumBundle\Domain\Event\ThreadStarted;
use Phil\ForumBundle\Domain\Event\VisibilityChanged;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\ModerationRefused;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Thread;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Starting, revising and deleting threads, and what moderators do to them: pin, close and open, archive, move, hide
 * and show, slow down, and set a timer.
 *
 * The policy decides who starts a thread in a forum and who moderates it; the posting rules hold back new accounts.
 * The author or a moderator revises a thread; the author deletes it while it has no reply, a moderator at any time.
 * Each change is dispatched as a PSR-14 event that carries identifiers only. The service holds no state between calls.
 */
final readonly class Threads
{
    /** The furthest a timer is set, in days. */
    public const int MAX_TIMER_DAYS = 3650;

    public function __construct(
        private Board $board,
        private PostingRules $rules,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Starts a thread holding a link, a text or both, with tags the forum offers.
     *
     * @param list<string> $tags
     *
     * @throws ActionNotAllowed when the policy refuses the author a thread in the forum
     * @throws PostingRefused   when the author is a new account over its limits
     */
    public function start(string $author, string $forum, string $title, ?string $link, ?string $body, array $tags = []): Thread
    {
        $author = Identifier::member($author);
        $forum = $this->board->forum($forum);
        $this->board->allow(ForumAction::StartThread, $author, $forum->key());
        $now = $this->clock->now();
        $thread = new Thread(new Ulid()->toBase32(), $forum->key(), $author, $title, $link, $body, $forum->checkTags($tags), $now);

        if (!$this->board->moderates($author, $forum->key())) {
            $this->rules->checkThread($author, $thread->link(), $thread->body(), $now);
        }

        $this->board->rekey($thread, $now);
        $this->board->repository->save($thread);
        $this->events?->dispatch(new ThreadStarted($thread->id(), $forum->key(), $author));

        return $thread;
    }

    /**
     * Changes the title, the link, the text and the tags. The author or a moderator.
     *
     * @param list<string> $tags
     */
    public function revise(string $threadId, string $by, string $title, ?string $link, ?string $body, array $tags = []): Thread
    {
        $thread = $this->board->liveThread($threadId);
        $by = Identifier::member($by);
        $this->board->authorOrModerator($thread->author(), $by, $thread->forum(), 'revises a thread');
        $forum = $this->board->forum($thread->forum());

        if (!$this->board->moderates($by, $forum->key())) {
            $this->rules->checkLinks($by, Identifier::link($link), $body);
        }

        $tags = $forum->checkTags($tags);
        $now = $this->clock->now();
        $this->board->repository->revise($thread, function () use ($thread, $by, $title, $link, $body, $tags, $now): bool {
            $correction = $this->board->isCorrection($thread, $by, $now);

            return $thread->revise($title, $link, $body, $tags, $by, $now, $correction) && !$correction;
        });

        return $thread;
    }

    /**
     * Deletes a thread with its replies, votes and read marks. The author while it has no reply, a moderator at any
     * time.
     */
    public function delete(string $threadId, string $by): void
    {
        $thread = $this->board->thread($threadId);
        $by = Identifier::member($by);

        if (!$this->board->moderates($by, $thread->forum()) && ($thread->author() !== $by || null !== $thread->mergedInto() || [] !== $this->board->repository->postsIn($thread->id(), true, 1, 0))) {
            throw ActionNotAllowed::because('Only its author deletes a thread, before it has replies, or a moderator.');
        }

        $this->erase($thread, $by);
    }

    /**
     * Deletes the thread without checking who acts: the moderation queue applies its decision.
     *
     * @internal
     */
    public function erase(Thread $thread, string $by): void
    {
        $this->board->repository->remove($thread);
        $this->events?->dispatch(new ThreadDeleted($thread->id(), $thread->forum(), $by));
    }

    /**
     * Pins the thread at the top of its forum, or unpins it. A moderator.
     */
    public function pin(string $threadId, string $by, bool $pinned = true): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'pins a thread');
        $thread->pin($pinned);

        $this->board->repository->save($thread);

        return $thread;
    }

    /**
     * Closes the thread to replies; it stays listed and readable. A moderator.
     */
    public function close(string $threadId, string $by): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'closes a thread');

        if (!$thread->isClosed()) {
            $thread->close($this->clock->now());
            $this->board->repository->save($thread);
            $this->events?->dispatch(new ThreadClosed($thread->id(), $by));
        }

        return $thread;
    }

    /**
     * Opens a closed thread again. A moderator.
     */
    public function open(string $threadId, string $by): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'opens a thread');

        if ($thread->isClosed()) {
            $thread->open();
            $this->board->repository->save($thread);
            $this->events?->dispatch(new ThreadOpened($thread->id(), $by));
        }

        return $thread;
    }

    /**
     * Archives the thread: it takes no replies nor votes, leaves the listings, and loses its pin and timer. For good.
     * A moderator.
     */
    public function archive(string $threadId, string $by): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'archives a thread');
        $thread->archive($this->clock->now());

        $this->board->repository->save($thread);
        $this->events?->dispatch(new ThreadArchived($thread->id(), $by));

        return $thread;
    }

    /**
     * Hides the thread from members, or shows it again. A moderator; the moderation queue does it through its target.
     */
    public function show(string $threadId, string $by, Visibility $visibility): Thread
    {
        $thread = $this->board->thread($threadId);
        $by = Identifier::member($by);
        $this->board->moderator($by, $thread->forum(), 'hides or shows a thread');

        return $this->apply($thread, $visibility, $by);
    }

    /**
     * Sets the visibility without a person acting: the moderation queue applies its decision.
     *
     * @internal
     */
    public function apply(Thread $thread, Visibility $visibility, ?string $by = null): Thread
    {
        if ($thread->visibility() !== $visibility) {
            $thread->show($visibility);
            $this->board->repository->save($thread);
            $this->events?->dispatch(new VisibilityChanged($thread->id(), $thread->id(), $visibility->value, $by));
        }

        return $thread;
    }

    /**
     * Moves the thread to another forum; the tags that forum does not offer fall. A moderator of both forums.
     *
     * @throws ModerationRefused when the thread is in that forum already
     */
    public function move(string $threadId, string $by, string $toForum): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'moves a thread');
        $target = $this->board->forum($toForum);
        $this->board->moderator($by, $target->key(), 'moves a thread');
        $from = $thread->forum();

        if ($from === $target->key()) {
            throw ModerationRefused::because('The thread is in that forum already.');
        }

        $thread->moveTo($target->key(), array_values(array_intersect($thread->tags(), $target->tags())));
        $this->board->repository->save($thread);
        $this->events?->dispatch(new ThreadMoved($thread->id(), $from, $target->key(), $by));

        return $thread;
    }

    /**
     * The seconds between two replies of a member in the thread, apart from its forum's; the forum's when null. A
     * moderator.
     */
    public function slowDown(string $threadId, string $by, ?int $seconds): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'slows a thread down');
        $thread->slowDown($seconds);

        $this->board->repository->save($thread);

        return $thread;
    }

    /**
     * Sets the timer of the thread, replacing the one it had: close, open, archive or unpin it at an instant to come.
     * A closing for a while is a close now and a timer that opens. A moderator.
     */
    public function schedule(string $threadId, string $by, TimerAction $action, DateTimeImmutable $at): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'sets a timer');
        $now = $this->clock->now();

        if ($at <= $now || $at > $now->modify(\sprintf('+%d days', self::MAX_TIMER_DAYS))) {
            throw InvalidForum::because(\sprintf('A timer falls due within %d days to come.', self::MAX_TIMER_DAYS));
        }

        $thread->schedule($action, $at);
        $this->board->repository->save($thread);

        return $thread;
    }

    /**
     * Removes the timer of the thread. A moderator.
     */
    public function clearTimer(string $threadId, string $by): Thread
    {
        $by = Identifier::member($by);
        $thread = $this->moderated($threadId, $by, 'removes a timer');
        $thread->clearTimer();

        $this->board->repository->save($thread);

        return $thread;
    }

    private function moderated(string $threadId, string $by, string $what): Thread
    {
        $thread = $this->board->liveThread($threadId);
        $this->board->moderator($by, $thread->forum(), $what);

        return $thread;
    }
}
