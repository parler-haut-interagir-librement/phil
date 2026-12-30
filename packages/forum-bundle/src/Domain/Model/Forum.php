<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Identifier;

/**
 * A forum: a course, a group, a category, under the key the application gives it. It may sit under a parent forum,
 * whose moderators and policy it inherits; it offers the tags its threads choose from, may require one, slows replies
 * down by a number of seconds, and archives its threads after days without activity.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_forum_forum_parent', columns: ['parent_key'])]
final class Forum
{
    public const string TABLE = 'phil_forum_forum';

    /** The longest slow mode, in seconds: a day. */
    public const int MAX_SLOW_MODE = 86_400;

    /** The longest inactivity before an archive, in days. */
    public const int MAX_ARCHIVE_DAYS = 3650;

    #[ORM\Id]
    #[ORM\Column(name: 'forum_key', length: Identifier::MAX_FORUM_LENGTH)]
    private string $key;

    #[ORM\Column(name: 'parent_key', length: Identifier::MAX_FORUM_LENGTH, nullable: true)]
    private ?string $parent;

    #[ORM\Column(name: 'title', length: Identifier::MAX_FORUM_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'description', length: Identifier::MAX_DESCRIPTION_LENGTH, nullable: true)]
    private ?string $description = null;

    /** @var list<string> */
    #[ORM\Column(name: 'tags', type: Types::JSON)]
    private array $tags = [];

    #[ORM\Column(name: 'require_tag', type: Types::BOOLEAN)]
    private bool $requireTag = false;

    #[ORM\Column(name: 'slow_mode', type: Types::INTEGER)]
    private int $slowMode = 0;

    #[ORM\Column(name: 'archive_after_days', type: Types::INTEGER, nullable: true)]
    private ?int $archiveAfterDays = null;

    public function __construct(string $key, string $title, ?string $parent = null)
    {
        $this->key = Identifier::forum($key);
        $this->title = Identifier::forumTitle($title);
        $this->moveUnder($parent);
    }

    public function rename(string $title, ?string $description): void
    {
        $this->title = Identifier::forumTitle($title);
        $this->description = Identifier::description($description);
    }

    /**
     * Places the forum under another, or at the top when null. The services check the depth and the cycles.
     */
    public function moveUnder(?string $parent): void
    {
        $parent = null === $parent ? null : Identifier::forum($parent);

        if ($parent === $this->key) {
            throw InvalidForum::because('A forum is not its own parent.');
        }

        $this->parent = $parent;
    }

    /**
     * The tags the threads choose from, and whether each thread carries at least one.
     *
     * @param iterable<mixed> $tags
     */
    public function offerTags(iterable $tags, bool $required): void
    {
        $tags = Identifier::tags($tags, Identifier::MAX_TAGS_PER_FORUM);

        if ($required && [] === $tags) {
            throw InvalidForum::because('A forum that requires a tag offers at least one.');
        }

        $this->tags = $tags;
        $this->requireTag = $required;
    }

    /**
     * The seconds a member waits between two replies in a thread of the forum; 0 for none.
     */
    public function slowDown(int $seconds): void
    {
        if ($seconds < 0 || $seconds > self::MAX_SLOW_MODE) {
            throw InvalidForum::because(\sprintf('A slow mode is 0 to %d seconds.', self::MAX_SLOW_MODE));
        }

        $this->slowMode = $seconds;
    }

    /**
     * The days without activity after which a thread is archived; never when null.
     */
    public function archiveAfter(?int $days): void
    {
        if (null !== $days && ($days < 1 || $days > self::MAX_ARCHIVE_DAYS)) {
            throw InvalidForum::because(\sprintf('A thread is archived after 1 to %d days without activity, or never.', self::MAX_ARCHIVE_DAYS));
        }

        $this->archiveAfterDays = $days;
    }

    /**
     * The tags of a thread, checked against the offer: known, at most five, and one at least when required.
     *
     * @param iterable<mixed> $tags
     *
     * @return list<string>
     */
    public function checkTags(iterable $tags): array
    {
        $tags = Identifier::tags($tags, Identifier::MAX_TAGS_PER_THREAD);
        $unknown = array_diff($tags, $this->tags);

        if ([] !== $unknown) {
            throw InvalidForum::because(\sprintf('The forum offers no tag "%s".', implode('", "', $unknown)));
        }

        if ($this->requireTag && [] === $tags) {
            throw InvalidForum::because('A thread of this forum carries at least one tag.');
        }

        return $tags;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function parent(): ?string
    {
        return $this->parent;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return $this->tags;
    }

    public function requiresTag(): bool
    {
        return $this->requireTag;
    }

    public function slowMode(): int
    {
        return $this->slowMode;
    }

    public function archiveAfterDays(): ?int
    {
        return $this->archiveAfterDays;
    }
}
