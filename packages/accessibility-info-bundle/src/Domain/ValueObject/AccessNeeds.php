<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\ValueObject;

use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;

/**
 * What a participant declares needing to take part: the supports of the information, a support person, and a note in
 * their own words. A health detail may hide in the note: the needs are only kept sealed, and only organisers read them.
 */
final readonly class AccessNeeds
{
    public const int NOTE = 1000;

    /**
     * @param list<Feature> $features each once, in the order of the cases of Feature
     */
    private function __construct(
        public array $features,
        public bool $supportPerson,
        public ?string $note,
    ) {
    }

    /**
     * @param iterable<Feature> $features
     *
     * @throws InvalidAccessNeeds when the note is not UTF-8, is longer than 1000 characters or holds a control character
     */
    public static function of(iterable $features, bool $supportPerson = false, ?string $note = null): self
    {
        $chosen = [];

        foreach ($features as $feature) {
            $chosen[$feature->value] = $feature;
        }

        if (null !== $note && !mb_check_encoding($note, 'UTF-8')) {
            throw InvalidAccessNeeds::because('The note is not UTF-8.');
        }

        $note = null === $note ? null : trim($note);

        if (null !== $note && mb_strlen($note) > self::NOTE) {
            throw InvalidAccessNeeds::because(\sprintf('The note is longer than %d characters.', self::NOTE));
        }

        // Line breaks are kept, the paragraphs of the participant; any other control character is refused.
        if (null !== $note && 1 === preg_match('/[^\P{Cc}\n]/u', $note)) {
            throw InvalidAccessNeeds::because('The note holds a control character other than a line break.');
        }

        return new self(
            array_values(array_filter(Feature::cases(), static fn (Feature $feature): bool => isset($chosen[$feature->value]))),
            $supportPerson,
            '' === $note ? null : $note,
        );
    }

    public function isEmpty(): bool
    {
        return [] === $this->features && !$this->supportPerson && null === $this->note;
    }

    public function needs(Feature $feature): bool
    {
        return \in_array($feature, $this->features, true);
    }

    /**
     * @return array{features: list<string>, support_person: bool, note: string|null}
     */
    public function toArray(): array
    {
        return [
            'features' => array_map(static fn (Feature $feature): string => $feature->value, $this->features),
            'support_person' => $this->supportPerson,
            'note' => $this->note,
        ];
    }

    /**
     * @throws InvalidAccessNeeds when the data is not the form toArray() writes
     */
    public static function fromArray(mixed $data): self
    {
        if (!\is_array($data) || ['features', 'note', 'support_person'] !== self::sortedKeys($data)) {
            throw InvalidAccessNeeds::because('The access needs are a map of exactly "features", "support_person" and "note".');
        }

        if (!\is_array($data['features']) || !array_is_list($data['features'])) {
            throw InvalidAccessNeeds::because('"features" is a list.');
        }

        $features = [];

        foreach ($data['features'] as $value) {
            $feature = \is_string($value) ? Feature::tryFrom($value) : null;

            if (null === $feature) {
                throw InvalidAccessNeeds::because('"features" holds something other than a feature of phil/accessibility-info.');
            }

            $features[] = $feature;
        }

        if (!\is_bool($data['support_person'])) {
            throw InvalidAccessNeeds::because('"support_person" is a boolean.');
        }

        if (null !== $data['note'] && !\is_string($data['note'])) {
            throw InvalidAccessNeeds::because('"note" is a string or null.');
        }

        return self::of($features, $data['support_person'], $data['note']);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<array-key>
     */
    private static function sortedKeys(array $data): array
    {
        $keys = array_keys($data);
        sort($keys);

        return $keys;
    }
}
