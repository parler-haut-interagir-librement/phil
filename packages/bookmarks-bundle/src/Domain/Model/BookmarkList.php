<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Identifier;

/**
 * A named list of a member's bookmarks, a folder: each bookmark sits in one list at most. Its name is unique among the
 * member's lists whatever its case. Shared by a secret link, of which only the SHA-256 is kept.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_bookmark_list_name', columns: ['member', 'name_key'])]
#[ORM\UniqueConstraint(name: 'phil_bookmark_list_share', columns: ['share_hash'])]
final class BookmarkList
{
    public const string TABLE = 'phil_bookmark_list';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'name', length: Identifier::MAX_LIST_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(name: 'name_key', length: Identifier::MAX_LIST_NAME_LENGTH)]
    private string $nameKey;

    #[ORM\Column(name: 'share_hash', length: 64, nullable: true, options: ['fixed' => true])]
    private ?string $shareHash = null;

    #[ORM\Column(name: 'shared_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $sharedAt = null;

    public function __construct(
        string $id,
        string $member,
        string $name,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'list');
        $this->member = Identifier::member($member);
        $this->name = Identifier::listName($name);
        $this->nameKey = Identifier::nameKey($name);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** The name in lowercase, unique among the member's lists. */
    public function nameKey(): string
    {
        return $this->nameKey;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(string $name): void
    {
        $this->name = Identifier::listName($name);
        $this->nameKey = Identifier::nameKey($name);
    }

    public function isShared(): bool
    {
        return null !== $this->shareHash;
    }

    /** The SHA-256 of the secret link, in hexadecimal; null when the list is not shared. */
    public function shareHash(): ?string
    {
        return $this->shareHash;
    }

    /** When the current link was made; null when the list is not shared. */
    public function sharedAt(): ?DateTimeImmutable
    {
        return $this->sharedAt;
    }

    /**
     * Shares the list by a new link, of which only the SHA-256 is given: the link made before stops working.
     */
    public function share(string $hash, DateTimeImmutable $at): void
    {
        if (1 !== preg_match('/^[0-9a-f]{64}$/D', $hash)) {
            throw InvalidBookmark::because('A shared link is kept as its SHA-256, in 64 lowercase hexadecimal digits.');
        }

        $this->shareHash = $hash;
        $this->sharedAt = $at;
    }

    public function unshare(): void
    {
        $this->shareHash = null;
        $this->sharedAt = null;
    }
}
