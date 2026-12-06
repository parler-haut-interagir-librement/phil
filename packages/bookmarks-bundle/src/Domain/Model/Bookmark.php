<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * A member's bookmark on a target of the application, one per member and target: the label the target had when it was
 * kept, the member's note, the list it is filed in, the date of its reminder, and the date its target was removed,
 * when it was. Private: only its member reads it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_bookmark_target', columns: ['member', 'target_type', 'target_id'])]
#[ORM\Index(name: 'phil_bookmark_recent', columns: ['member', 'created_at'])]
#[ORM\Index(name: 'phil_bookmark_in_list', columns: ['list_id'])]
#[ORM\Index(name: 'phil_bookmark_remind', columns: ['remind_at'])]
#[ORM\Index(name: 'phil_bookmark_of_target', columns: ['target_type', 'target_id'])]
final class Bookmark
{
    public const string TABLE = 'phil_bookmark';

    /** How far ahead a reminder is set, at most. */
    public const string LATEST_REMINDER = '+10 years';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'target_type', length: Identifier::MAX_TYPE_LENGTH)]
    private string $targetType;

    #[ORM\Column(name: 'target_id', length: Identifier::MAX_TARGET_ID_LENGTH)]
    private string $targetId;

    #[ORM\Column(name: 'label', length: Identifier::MAX_LABEL_LENGTH)]
    private string $label;

    #[ORM\Column(name: 'note', type: 'text')]
    private string $note = '';

    #[ORM\Column(name: 'list_id', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $listId = null;

    #[ORM\Column(name: 'remind_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $remindAt = null;

    #[ORM\Column(name: 'reminded_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $remindedAt = null;

    #[ORM\Column(name: 'target_removed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $targetRemovedAt = null;

    public function __construct(
        string $id,
        string $member,
        Target $target,
        string $label,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'bookmark');
        $this->member = Identifier::member($member);
        $this->targetType = $target->type;
        $this->targetId = $target->id;
        $this->label = Identifier::label($label);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function target(): Target
    {
        return new Target($this->targetType, $this->targetId);
    }

    /** The title the target had when it was bookmarked, or the one the application gave it since. */
    public function label(): string
    {
        return $this->label;
    }

    public function note(): string
    {
        return $this->note;
    }

    public function listId(): ?string
    {
        return $this->listId;
    }

    /** When the member wants to be reminded of the target; null when no reminder waits. */
    public function remindAt(): ?DateTimeImmutable
    {
        return $this->remindAt;
    }

    /** When the latest reminder was sent. */
    public function remindedAt(): ?DateTimeImmutable
    {
        return $this->remindedAt;
    }

    /** When the application said the target was removed: the bookmark stays, and says so. */
    public function targetRemovedAt(): ?DateTimeImmutable
    {
        return $this->targetRemovedAt;
    }

    public function isTargetRemoved(): bool
    {
        return $this->targetRemovedAt instanceof DateTimeImmutable;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function annotate(string $note): void
    {
        $this->note = Identifier::note($note);
    }

    /** Files the bookmark in a list, or out of any when null. */
    public function file(?string $listId): void
    {
        $this->listId = null === $listId ? null : Identifier::id($listId, 'list');
    }

    /**
     * Sets the date of the reminder, after the moment given and at most ten years later, or takes the reminder away
     * when null.
     */
    public function remind(?DateTimeImmutable $at, DateTimeImmutable $now): void
    {
        if ($at instanceof DateTimeImmutable && ($at <= $now || $at > $now->modify(self::LATEST_REMINDER))) {
            throw InvalidBookmark::because('A reminder is set in the future, ten years ahead at most.');
        }

        $this->remindAt = $at;
    }

    /** Saves the reminder as sent: none waits until the member sets another. */
    public function reminded(DateTimeImmutable $at): void
    {
        $this->remindAt = null;
        $this->remindedAt = $at;
    }

    public function relabel(string $label): void
    {
        $this->label = Identifier::label($label);
    }

    /** Marks the target removed; the first date is kept. */
    public function targetRemoved(DateTimeImmutable $at): void
    {
        $this->targetRemovedAt ??= $at;
    }
}
