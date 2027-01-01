<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;

/**
 * The value a member gives a field the application declares, and who sees it. A filterable field keeps the key the
 * directory compares.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_profiles_field_filter', columns: ['name', 'filter_key'])]
final class ProfileField
{
    public const string TABLE = 'phil_profiles_field';

    #[ORM\Id]
    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Id]
    #[ORM\Column(name: 'name', length: Identifier::MAX_FIELD_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(name: 'value', type: 'text')]
    private string $value;

    #[ORM\Column(name: 'filter_key', length: Identifier::MAX_LINE_LENGTH, nullable: true)]
    private ?string $filterKey;

    #[ORM\Column(name: 'audience', length: 16)]
    private string $audience;

    public function __construct(string $member, FieldDefinition $definition, string $value, Audience $audience)
    {
        $this->member = Identifier::member($member);
        $this->name = $definition->name;
        $this->value = $definition->normalize($value);
        $this->filterKey = $definition->filterable ? Identifier::key($this->value) : null;
        $this->audience = $audience->value;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function value(): string
    {
        return $this->value;
    }

    /**
     * The key the directory compares, or null for a field it does not filter on.
     */
    public function filterKey(): ?string
    {
        return $this->filterKey;
    }

    /**
     * Whether the member erased the value; the row keeps the audience they chose for the next one.
     */
    public function isEmpty(): bool
    {
        return '' === $this->value;
    }

    public function audience(): Audience
    {
        return Audience::from($this->audience);
    }

    public function change(FieldDefinition $definition, string $value, Audience $audience): void
    {
        $this->value = $definition->normalize($value);
        $this->filterKey = $definition->filterable ? Identifier::key($this->value) : null;
        $this->audience = $audience->value;
    }

    /**
     * Erases the value and keeps who sees the next one.
     */
    public function clear(Audience $audience): void
    {
        $this->value = '';
        $this->filterKey = null;
        $this->audience = $audience->value;
    }
}
