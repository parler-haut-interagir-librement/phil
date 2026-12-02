<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\ValueObject;

use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;

/**
 * The fields the application offers, by name, in the order it declares them.
 */
final readonly class FieldDefinitions
{
    /** The most fields one application declares. */
    public const int MAX_FIELDS = 50;

    /** @var array<string, FieldDefinition> */
    private array $fields;

    /**
     * @param list<FieldDefinition> $fields
     */
    public function __construct(array $fields = [])
    {
        if (\count($fields) > self::MAX_FIELDS) {
            throw InvalidProfile::because(\sprintf('An application declares %d fields at most.', self::MAX_FIELDS));
        }

        $byName = [];

        foreach ($fields as $field) {
            if (isset($byName[$field->name])) {
                throw InvalidProfile::because(\sprintf('The field "%s" is declared twice.', $field->name));
            }

            $byName[$field->name] = $field;
        }

        $this->fields = $byName;
    }

    /**
     * The field of that name; refused when the application does not declare it.
     */
    public function get(string $name): FieldDefinition
    {
        return $this->fields[$name] ?? throw InvalidProfile::because(\sprintf('The application declares no field "%s".', mb_scrub(mb_substr($name, 0, 80))));
    }

    public function has(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    public function all(): array
    {
        return $this->fields;
    }
}
