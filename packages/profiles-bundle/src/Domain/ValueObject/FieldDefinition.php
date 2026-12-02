<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\ValueObject;

use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * A field the application offers on every profile: its name, what it holds, its bound, whether the directory filters
 * on it, and the audience a value gets when its member names none.
 */
final readonly class FieldDefinition
{
    /** The most values a choice lists. */
    public const int MAX_CHOICES = 100;

    /** @var list<string> */
    public array $choices;

    public string $name;

    public int $maxLength;

    /**
     * @param list<string> $choices   the values of a `Choice`, each a field name; empty for the other types
     * @param int          $maxLength the longest value, in characters for a line, in bytes for a text; ignored for an
     *                                address, bound by its own rule, and for a choice
     */
    public function __construct(
        string $name,
        public FieldType $type = FieldType::Line,
        int $maxLength = 120,
        array $choices = [],
        public bool $filterable = false,
        public Audience $defaultAudience = Audience::Members,
    ) {
        $this->name = Identifier::fieldName($name);

        $limit = FieldType::Text === $type ? Identifier::MAX_BIO_LENGTH : Identifier::MAX_LINE_LENGTH;

        if ($maxLength < 1 || $maxLength > $limit) {
            throw InvalidProfile::because(\sprintf('The field "%s" holds 1 to %d characters at most.', $name, $limit));
        }

        if ($filterable && !$type->isFilterable()) {
            throw InvalidProfile::because(\sprintf('The field "%s" is a %s: the directory filters on a line or a choice only.', $name, $type->value));
        }

        if (FieldType::Choice === $type) {
            if ([] === $choices || \count($choices) > self::MAX_CHOICES) {
                throw InvalidProfile::because(\sprintf('The choice "%s" lists 1 to %d values.', $name, self::MAX_CHOICES));
            }

            foreach ($choices as $choice) {
                Identifier::fieldName($choice);
            }

            $choices = array_values(array_unique($choices));
        } elseif ([] !== $choices) {
            throw InvalidProfile::because(\sprintf('Only a choice lists values; the field "%s" is a %s.', $name, $type->value));
        }

        $this->maxLength = $maxLength;
        $this->choices = $choices;
    }

    /**
     * The value given, checked against the definition and in the form the profile keeps.
     */
    public function normalize(string $value): string
    {
        return match ($this->type) {
            FieldType::Line => Identifier::line($value, $this->maxLength, \sprintf('value of "%s"', $this->name)),
            FieldType::Text => Identifier::text($value, $this->maxLength, \sprintf('value of "%s"', $this->name)),
            FieldType::Url => $this->address($value),
            FieldType::Choice => \in_array($value, $this->choices, true)
                ? $value
                : throw InvalidProfile::because(\sprintf('The field "%s" is one of its %d values.', $this->name, \count($this->choices))),
        };
    }

    private function address(string $value): string
    {
        try {
            $url = Url::fromString($value)->toString();
        } catch (InvalidUrl) {
            throw InvalidProfile::because(\sprintf('The field "%s" is a web address, http or https, on a public host.', $this->name));
        }

        if (\strlen($url) > Identifier::MAX_LINE_LENGTH) {
            throw InvalidProfile::because(\sprintf('The field "%s" is an address of %d characters at most.', $this->name, Identifier::MAX_LINE_LENGTH));
        }

        return $url;
    }
}
