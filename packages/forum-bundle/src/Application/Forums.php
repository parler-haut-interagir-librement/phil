<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application;

use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Domain\Model\Forum;

/**
 * Creating, arranging and setting up forums. The application calls it from its administration, which decides who may:
 * the service checks the shape of the tree — no cycle, at most eight levels — and nothing about the person acting.
 * It holds no state between calls.
 */
final readonly class Forums
{
    /** The most forums under one parent. */
    public const int MAX_CHILDREN = 500;

    public function __construct(
        private Board $board,
    ) {
    }

    /**
     * @throws InvalidForum when the key is taken, the parent unknown, or the forum would sit too deep
     */
    public function create(string $key, string $title, ?string $parent = null, ?string $description = null): Forum
    {
        $key = Identifier::forum($key);

        if ($this->board->repository->findForum($key) instanceof Forum) {
            throw InvalidForum::because(\sprintf('A forum has the key "%s" already.', $key));
        }

        $forum = new Forum($key, $title, $parent);
        $forum->rename($title, $description);
        $this->checkPlace($key, $parent);
        $this->board->repository->saveForum($forum);

        return $forum;
    }

    public function rename(string $key, string $title, ?string $description): Forum
    {
        $forum = $this->board->forum($key);
        $forum->rename($title, $description);

        $this->board->repository->saveForum($forum);

        return $forum;
    }

    /**
     * Places the forum under another, or at the top when null; the forums under it follow.
     *
     * @throws InvalidForum when the parent is the forum, one under it, unknown, or too deep
     */
    public function move(string $key, ?string $parent): Forum
    {
        $forum = $this->board->forum($key);
        $this->checkPlace($forum->key(), $parent);
        $forum->moveUnder($parent);
        $this->board->repository->saveForum($forum);

        return $forum;
    }

    /**
     * The tags the threads choose from, and whether each carries at least one. Threads keep the tags they have.
     *
     * @param list<string> $tags
     */
    public function offerTags(string $key, array $tags, bool $required = false): Forum
    {
        $forum = $this->board->forum($key);
        $forum->offerTags($tags, $required);

        $this->board->repository->saveForum($forum);

        return $forum;
    }

    /**
     * The seconds a member waits between two replies in a thread of the forum; 0 for none.
     */
    public function slowDown(string $key, int $seconds): Forum
    {
        $forum = $this->board->forum($key);
        $forum->slowDown($seconds);

        $this->board->repository->saveForum($forum);

        return $forum;
    }

    /**
     * The days without activity after which a thread of the forum is archived; never when null.
     */
    public function archiveAfter(string $key, ?int $days): Forum
    {
        $forum = $this->board->forum($key);
        $forum->archiveAfter($days);

        $this->board->repository->saveForum($forum);

        return $forum;
    }

    /**
     * Deletes a forum without threads nor forums under it.
     *
     * @throws ActionNotAllowed when it holds threads or forums
     */
    public function delete(string $key): void
    {
        $forum = $this->board->forum($key);

        if ($this->board->repository->countThreadsIn($forum->key()) > 0 || [] !== $this->board->repository->childrenOf($forum->key(), 1)) {
            throw ActionNotAllowed::because('Only a forum without threads nor forums under it is deleted.');
        }

        $this->board->repository->removeForum($forum);
    }

    /**
     * The forums under a parent, or at the top when null, by title then key.
     *
     * @return list<Forum>
     */
    public function childrenOf(?string $parent = null): array
    {
        return $this->board->repository->childrenOf(null === $parent ? null : Identifier::forum($parent), self::MAX_CHILDREN);
    }

    private function checkPlace(string $key, ?string $parent): void
    {
        if (null === $parent) {
            return;
        }

        $path = $this->board->path($parent);

        if (\in_array($key, $path, true)) {
            throw InvalidForum::because('A forum moves under neither itself nor a forum under it.');
        }

        if (\count($path) + $this->height($key, 1) > Board::MAX_DEPTH) {
            throw InvalidForum::because(\sprintf('A forum sits at most %d levels deep.', Board::MAX_DEPTH));
        }
    }

    /**
     * The levels of the forum and the forums under it: 1 for a forum without any.
     */
    private function height(string $key, int $depth): int
    {
        if ($depth > Board::MAX_DEPTH) {
            return $depth;
        }

        $height = 1;

        foreach ($this->board->repository->childrenOf($key, self::MAX_CHILDREN) as $child) {
            $height = max($height, 1 + $this->height($child->key(), $depth + 1));
        }

        return $height;
    }
}
