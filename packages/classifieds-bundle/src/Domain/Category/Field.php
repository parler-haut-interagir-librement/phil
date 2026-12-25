<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Category;

use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidCategory;
use Phil\Listings\Criterion;
use Phil\Listings\CriterionType;
use Phil\Listings\Exception\InvalidListing;

/**
 * A field of a category — the condition, the size, the edition —, as a typed criterion of phil/listings: one or more of
 * a set of choices, a whole number, or yes or no.
 *
 * The labels are messages of the application's own catalogue, or plain text.
 */
final readonly class Field
{
    public const string KEY_PATTERN = '/^[a-z][a-z0-9]*(?:[_-][a-z0-9]+)*$/D';

    public const int KEY_LENGTH = 40;

    /**
     * @param array<array-key, string> $choices the label of each choice, by its key, which PHP turns into an integer when it is one
     */
    private function __construct(
        public string $key,
        public CriterionType $type,
        public string $label,
        public bool $required,
        public array $choices,
        public bool $multiple,
        public int $min,
        public int $max,
    ) {
    }

    /**
     * @param array<array-key, string> $choices  the label of each choice, by its key
     * @param bool                     $multiple whether an ad may take several of them
     *
     * @throws InvalidCategory
     */
    public static function choice(string $key, string $label, array $choices, bool $required = false, bool $multiple = false): self
    {
        try {
            Criterion::choice($key, array_map(strval(...), array_keys($choices)));
        } catch (InvalidListing $invalidListing) {
            throw InvalidCategory::because(\sprintf('The field "%s": %s', $key, $invalidListing->getMessage()));
        }

        return new self(self::key($key), CriterionType::Choice, $label, $required, $choices, $multiple, 0, 0);
    }

    /**
     * @throws InvalidCategory
     */
    public static function number(string $key, string $label, int $min, int $max, bool $required = false): self
    {
        if ($min > $max) {
            throw InvalidCategory::because(\sprintf('The field "%s" runs from its minimum to its maximum; %d is above %d.', $key, $min, $max));
        }

        return new self(self::key($key), CriterionType::Range, $label, $required, [], false, $min, $max);
    }

    /**
     * @throws InvalidCategory
     */
    public static function flag(string $key, string $label, bool $required = false): self
    {
        return new self(self::key($key), CriterionType::Flag, $label, $required, [], false, 0, 0);
    }

    /**
     * Whether an ad may hold the value.
     */
    public function takes(mixed $value): bool
    {
        return match ($this->type) {
            CriterionType::Choice => \is_array($value) && $this->takesChoices($value) && ($this->multiple || 1 === \count($value)),
            CriterionType::Range => \is_int($value) && $value >= $this->min && $value <= $this->max,
            CriterionType::Flag => \is_bool($value),
        };
    }

    /**
     * What a search form asks of the field, as a criterion: one choice or a list of them, `4` or `2-6` for a number,
     * `0` or `1` for a flag.
     *
     * @return Criterion|null null when the field does not take it
     */
    public function wanted(mixed $value): ?Criterion
    {
        $name = AdQuery::fieldName($this->key);

        if (CriterionType::Choice === $this->type) {
            $choices = \is_string($value) ? [$value] : $value;

            return \is_array($choices) && $this->takesChoices($choices) ? Criterion::choice($name, $choices) : null;
        }

        if (!\is_string($value)) {
            return null;
        }

        if (CriterionType::Flag === $this->type) {
            return \in_array($value, ['0', '1'], true) ? Criterion::flag($name, '1' === $value) : null;
        }

        if (1 !== preg_match('/^(-?\d{1,9})(?:-(-?\d{1,9}))?$/D', $value, $ends)) {
            return null;
        }

        $min = (int) $ends[1];
        $max = (int) ($ends[2] ?? $ends[1]);

        return $min <= $max ? Criterion::range($name, $min, $max) : null;
    }

    /**
     * @param array<array-key, mixed> $choices
     *
     * @phpstan-assert-if-true non-empty-list<string> $choices
     */
    private function takesChoices(array $choices): bool
    {
        return [] !== $choices
            && array_is_list($choices)
            && \count($choices) <= \count($this->choices)
            && array_all($choices, fn (mixed $choice): bool => \is_string($choice) && isset($this->choices[$choice]));
    }

    private static function key(string $key): string
    {
        if (\strlen($key) > self::KEY_LENGTH || 1 !== preg_match(self::KEY_PATTERN, $key)) {
            throw InvalidCategory::because(\sprintf('The key of a field is 1 to %d lowercase ASCII letters and digits after a letter, in segments separated by "_" or "-"; "%s" is not.', self::KEY_LENGTH, $key));
        }

        return $key;
    }
}
