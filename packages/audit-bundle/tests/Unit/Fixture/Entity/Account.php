<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\AuditBundle\Application\Attribute\AuditIgnore;
use Phil\AuditBundle\Application\Attribute\AuditPersonal;
use Phil\AuditBundle\Application\Contract\Auditable;
use Phil\AuditBundle\Domain\Chain\Subject;

/**
 * An audited entity with a field of every kind the Doctrine source tells apart.
 */
#[ORM\Entity]
class Account extends Person implements Auditable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(nullable: true)]
    #[AuditPersonal]
    public ?string $email = null;

    #[ORM\Column(nullable: true)]
    #[AuditPersonal]
    public ?int $birthYear = null;

    /**
     * The subject type the entity names, not mapped.
     */
    public string $auditType = 'account';

    #[ORM\Column(nullable: true)]
    #[AuditIgnore]
    public ?string $nickname = null;

    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(enumType: Level::class)]
    public Level $level = Level::Basic;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    public array $tags = [];

    #[ORM\ManyToOne(targetEntity: self::class)]
    public ?Account $sponsor = null;

    /** @var Collection<int, Account> */
    #[ORM\ManyToMany(targetEntity: self::class)]
    public Collection $friends;

    #[ORM\Embedded(class: Address::class)]
    #[AuditPersonal]
    public Address $address;

    public function __construct(
        #[ORM\Column]
        public string $name,
    ) {
        $this->friends = new ArrayCollection();
        $this->address = new Address();
    }

    #[Override]
    public function auditSubject(): Subject
    {
        return Subject::of($this->auditType, (string) $this->id);
    }
}
