<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Psr\Clock\ClockInterface;

/**
 * Votes for threads and replies: one per member and subject, never against, never for one's own post, never in an
 * archived thread. The count is read again from the votes after each change. The service holds no state between
 * calls.
 */
final readonly class Votes
{
    public function __construct(
        private Board $board,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Votes for the thread or the reply the identifier names, and returns its count of votes.
     *
     * @throws ActionNotAllowed when the policy refuses, the post is the voter's own, hidden, or its thread archived
     */
    public function vote(string $subjectId, string $voter): int
    {
        [$thread, $post] = $this->subject($subjectId);
        $voter = Identifier::member($voter);
        $this->board->allow(ForumAction::Vote, $voter, $thread->forum());

        if (($post?->author() ?? $thread->author()) === $voter) {
            throw ActionNotAllowed::because('A member votes for the posts of others.');
        }

        if ($thread->isHidden() || true === $post?->isHidden()) {
            throw ActionNotAllowed::because('A hidden post takes no votes.');
        }

        if (!$this->board->repository->vote($subjectId, $voter) instanceof Vote) {
            $this->board->repository->saveVote(new Vote($subjectId, $thread->id(), $voter, $this->clock->now()));
        }

        return $this->recount($thread, $post);
    }

    /**
     * Withdraws the member's vote, and returns the count of votes.
     */
    public function unvote(string $subjectId, string $voter): int
    {
        [$thread, $post] = $this->subject($subjectId);
        $vote = $this->board->repository->vote($subjectId, Identifier::member($voter));

        if ($vote instanceof Vote) {
            $this->board->repository->removeVotes([$vote]);
        }

        return $this->recount($thread, $post);
    }

    /**
     * @return array{Thread, ?Post}
     */
    private function subject(string $subjectId): array
    {
        $subjectId = Identifier::id($subjectId, 'post');
        $post = $this->board->repository->findPost($subjectId);
        $thread = $this->board->liveThread($post?->threadId() ?? $subjectId);

        return [$thread, $post];
    }

    private function recount(Thread $thread, ?Post $post): int
    {
        if (!$post instanceof Post) {
            $this->board->recount($thread, $this->clock->now());
            $this->board->repository->save($thread);

            return $thread->upvotes();
        }

        $post->countVotes($this->board->repository->countVotes($post->id()));
        $this->board->repository->savePost($post);

        return $post->upvotes();
    }
}
