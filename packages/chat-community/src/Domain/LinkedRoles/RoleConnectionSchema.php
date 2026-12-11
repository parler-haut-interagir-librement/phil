<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\LinkedRoles;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The criteria one site offers to linked roles: five at most, the limit Discord sets per application.
 */
final readonly class RoleConnectionSchema
{
    public const int MAXIMUM = 5;

    /** @var array<string, RoleMetadata> */
    public array $metadata;

    public function __construct(RoleMetadata ...$metadata)
    {
        if (\count($metadata) > self::MAXIMUM) {
            throw new InvalidArgumentException(\sprintf('A site offers %d metadata at most to linked roles.', self::MAXIMUM));
        }

        $byKey = [];

        foreach ($metadata as $entry) {
            if (isset($byKey[$entry->key])) {
                throw new InvalidArgumentException(\sprintf('The metadata key "%s" is declared twice.', $entry->key));
            }

            $byKey[$entry->key] = $entry;
        }

        $this->metadata = $byKey;
    }

    /**
     * The five criteria a site offers unless it declares its own; the application supplies their values.
     */
    public static function defaults(): self
    {
        return new self(
            new RoleMetadata('member_since', 'Member for', 'Days since joining the community', MetadataType::DatetimeLessThanOrEqual, ['fr' => 'Membre depuis'], ['fr' => 'Jours depuis l’arrivée dans la communauté']),
            new RoleMetadata('trust_level', 'Trust level', 'Trust level reached on the site', MetadataType::IntegerGreaterThanOrEqual, ['fr' => 'Niveau de confiance'], ['fr' => 'Niveau de confiance atteint sur le site']),
            new RoleMetadata('active_membership', 'Active membership', 'Holds an active membership', MetadataType::BooleanEqual, ['fr' => 'Adhésion active'], ['fr' => 'Détient une adhésion active']),
            new RoleMetadata('badges', 'Badges', 'Number of badges earned', MetadataType::IntegerGreaterThanOrEqual, ['fr' => 'Badges'], ['fr' => 'Nombre de badges obtenus']),
            new RoleMetadata('organizer', 'Organizer', 'Organizes for the community', MetadataType::BooleanEqual, ['fr' => 'Organisation'], ['fr' => 'Organise pour la communauté']),
        );
    }

    /**
     * A member's values, checked against the criteria: a value left null is not sent, so the member meets no
     * threshold on it.
     *
     * @param array<string, bool|int|DateTimeImmutable|null> $values
     */
    public function connection(array $values, ?string $platformName = null, ?string $platformUsername = null): RoleConnection
    {
        $checked = [];

        foreach ($values as $key => $value) {
            $metadata = $this->metadata[$key] ?? throw new InvalidArgumentException(\sprintf('The metadata key "%s" is not in the schema.', $key));

            if (null === $value) {
                continue;
            }

            if (!$metadata->type->accepts($value)) {
                throw new InvalidArgumentException(\sprintf('The value of "%s" does not fit its type, %s.', $key, $metadata->type->name));
            }

            $checked[$key] = $value;
        }

        return new RoleConnection($checked, $platformName, $platformUsername);
    }
}
