<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Version;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Phil\DoctrineBehaviours\BlameableEntity;
use Phil\DoctrineBehaviours\Contract\Blameable;

/**
 * A frozen version of a record: its number, what it held, and when it was frozen. Written once by `Versions`, never
 * edited but by an erasure: `VersionEraser` takes the personal fields out of `state` and dates it in `redacted_at`, and
 * `Versions` refuses to go back to it. It is `Blameable`, so `created_by` names who froze it and `BlameEraser` reaches
 * it. A record is designated by its root table and its identifier, which last through a rename of its class.
 */
#[ORM\Entity]
#[ORM\AttributeOverrides([
    new ORM\AttributeOverride(name: 'createdBy', column: new ORM\Column(name: 'created_by', type: Types::STRING, length: self::MAX_AUTHOR_LENGTH, nullable: true)),
    new ORM\AttributeOverride(name: 'updatedBy', column: new ORM\Column(name: 'updated_by', type: Types::STRING, length: self::MAX_AUTHOR_LENGTH, nullable: true)),
])]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_record_version_number', columns: ['subject_table', 'subject_id', 'version_number'])]
#[ORM\Index(name: 'phil_record_version_created_by', columns: ['subject_table', 'created_by'])]
#[ORM\Index(name: 'phil_record_version_updated_by', columns: ['subject_table', 'updated_by'])]
class RecordVersion implements Blameable
{
    use BlameableEntity;

    public const string TABLE = 'phil_record_version';

    /** Room for a reference to a resource, `member:…`, as well as for a plain identifier. */
    public const int MAX_AUTHOR_LENGTH = 320;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    protected ?int $id = null;

    #[ORM\Column(name: 'redacted_at', type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    protected ?DateTimeImmutable $redactedAt = null;

    /**
     * @param array<string, mixed> $state
     */
    public function __construct(
        #[ORM\Column(name: 'subject_table', type: Types::STRING, length: 128)]
        protected string $subjectTable,
        #[ORM\Column(name: 'subject_id', type: Types::STRING, length: 255)]
        protected string $subjectId,
        #[ORM\Column(name: 'version_number', type: Types::INTEGER)]
        protected int $number,
        #[ORM\Column(name: 'state', type: Types::JSON)]
        protected array $state,
        #[ORM\Column(name: 'frozen_at', type: Types::DATETIME_UTC_IMMUTABLE)]
        protected DateTimeImmutable $frozenAt,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function subjectTable(): string
    {
        return $this->subjectTable;
    }

    public function subjectId(): string
    {
        return $this->subjectId;
    }

    public function number(): int
    {
        return $this->number;
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return $this->state;
    }

    public function frozenAt(): DateTimeImmutable
    {
        return $this->frozenAt;
    }

    /**
     * When an erasure took the personal fields out of the version, or null.
     */
    public function redactedAt(): ?DateTimeImmutable
    {
        return $this->redactedAt;
    }

    public function isRedacted(): bool
    {
        return $this->redactedAt instanceof DateTimeImmutable;
    }
}
