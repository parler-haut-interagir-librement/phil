<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use DateTimeImmutable;
use Phil\ForumBundle\Application\Contract\InteractionsInterface;
use Phil\ForumBundle\Application\Contract\NewcomersInterface;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Thread;

/**
 * What a forum checks before it takes a thread or a reply from a member who does not moderate it: the limits of new
 * accounts over the last 24 hours, their links, the slow mode, the blocks between members. It holds no state between
 * calls.
 */
final readonly class PostingRules
{
    /** The most threads or replies a day a limit allows. */
    public const int MAX_PER_DAY = 1000;

    private const string LINK = '~(?:\bhttps?://|\bwww\.)~i';

    /**
     * @param int  $threadsPerDay the threads a new account starts in 24 hours
     * @param int  $repliesPerDay the replies a new account posts in 24 hours
     * @param bool $links         whether a new account posts links
     */
    public function __construct(
        private ForumRepositoryInterface $repository,
        private NewcomersInterface $newcomers,
        private InteractionsInterface $interactions,
        private int $threadsPerDay = 3,
        private int $repliesPerDay = 20,
        private bool $links = false,
    ) {
        foreach ([$threadsPerDay, $repliesPerDay] as $limit) {
            if ($limit < 0 || $limit > self::MAX_PER_DAY) {
                throw InvalidForum::because(\sprintf('A new account posts 0 to %d threads or replies a day.', self::MAX_PER_DAY));
            }
        }
    }

    /**
     * @throws PostingRefused when a new account reached its threads of the day, or may not post its link
     */
    public function checkThread(string $author, ?string $link, ?string $body, DateTimeImmutable $now): void
    {
        if (!$this->newcomers->isNewcomer($author)) {
            return;
        }

        $this->refuseLinks(null !== $link || $this->holdsLink($body));

        if ($this->repository->countThreadsSince($author, $now->modify('-1 day')) >= $this->threadsPerDay) {
            throw PostingRefused::because(\sprintf('A new account starts at most %d threads a day.', $this->threadsPerDay));
        }
    }

    /**
     * @param ?string $recipient the author of the thread or of the post replied to
     *
     * @throws ActionNotAllowed when the recipient blocks the author
     * @throws PostingRefused   when the slow mode asks to wait, or a new account reached its replies of the day or may
     *                          not post its link
     */
    public function checkReply(Forum $forum, Thread $thread, string $author, string $body, ?string $recipient, DateTimeImmutable $now): void
    {
        if (null !== $recipient && $recipient !== $author && !$this->interactions->mayReply($author, $recipient)) {
            throw ActionNotAllowed::because('The member replied to does not take replies from you.');
        }

        $slowMode = $thread->slowMode() ?? $forum->slowMode();
        $last = $slowMode > 0 ? $this->repository->lastReplyBy($thread->id(), $author) : null;

        if ($last instanceof DateTimeImmutable) {
            $wait = $last->getTimestamp() + $slowMode - $now->getTimestamp();

            if ($wait > 0) {
                throw PostingRefused::wait(\sprintf('The thread takes one reply every %d seconds from each member.', $slowMode), $wait);
            }
        }

        if (!$this->newcomers->isNewcomer($author)) {
            return;
        }

        $this->refuseLinks($this->holdsLink($body));

        if ($this->repository->countRepliesSince($author, $now->modify('-1 day')) >= $this->repliesPerDay) {
            throw PostingRefused::because(\sprintf('A new account posts at most %d replies a day.', $this->repliesPerDay));
        }
    }

    /**
     * @throws PostingRefused when a new account revises a post to hold a link it may not post
     */
    public function checkLinks(string $author, ?string $link, ?string $body): void
    {
        if ($this->newcomers->isNewcomer($author)) {
            $this->refuseLinks(null !== $link || $this->holdsLink($body));
        }
    }

    private function refuseLinks(bool $holdsLink): void
    {
        if ($holdsLink && !$this->links) {
            throw PostingRefused::because('A new account posts no links yet.');
        }
    }

    private function holdsLink(?string $text): bool
    {
        return null !== $text && 1 === preg_match(self::LINK, $text);
    }
}
