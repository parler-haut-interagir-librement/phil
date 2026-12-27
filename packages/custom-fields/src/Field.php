<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidFormula;
use Phil\CustomFields\Internal\Normalizer;

/**
 * One custom field: its key, type and label, what it accepts, who sees it, and for a formula field what it computes.
 *
 * Everything is checked when the field is built, its default included, so that a field that exists is a field the
 * validator can use.
 */
final readonly class Field
{
    public const int MAX_LABEL = 255;

    public const int MAX_CHOICES = 1_000;

    public const int TEXT_LENGTH = 255;

    public const int LONG_TEXT_LENGTH = 65_535;

    public const int MAX_TEXT_LENGTH = 65_535;

    public const int MAX_LONG_TEXT_LENGTH = 1_000_000;

    public const int MAX_SCALE = 10;

    /** Words of the formula language, which a formula could not read as fields. */
    public const array RESERVED_KEYS = ['and', 'or', 'not', 'true', 'false', 'null'];

    /**
     * The default value, read as the field's type; `null` without default.
     *
     * @var int|string|bool|list<string>|null
     */
    public int|string|bool|array|null $default;

    /** The parsed formula of a formula field. */
    public ?Formula $formula;

    /**
     * @param string                $key        lowercase letters, digits and `_`, from a letter, 63 characters at most:
     *                                          the name of the value in a record and in formulas
     * @param list<string>          $choices    the values of a choice or multiple-choice field, in display order
     * @param int|float|string|null $min        the fewest characters (text) or choices (multiple choice), the
     *                                          smallest number (integer, decimal) or the earliest `YYYY-MM-DD` date
     * @param int|float|string|null $max        the most characters or choices, the largest number, the latest date
     * @param int                   $scale      the decimals kept by a decimal field and a formula's result, 0 to 10
     * @param ?string               $formula    what a formula field computes
     * @param ?string               $permission the permission a restricted field needs
     * @param ?string               $section    the group the field is shown in, for the forms
     * @param ?string               $removedIn  the version of the application that removes the field, which makes it
     *                                          deprecated: it works as before while its values are moved
     * @param ?Condition            $shownWhen  the value of another field that shows this one; always shown without it
     *
     * @throws InvalidDefinition when an option is out of bounds or does not suit the type
     */
    public function __construct(
        public string $key,
        public FieldType $type,
        public string $label,
        public bool $required = false,
        mixed $default = null,
        public array $choices = [],
        public int|float|string|null $min = null,
        public int|float|string|null $max = null,
        public int $scale = 2,
        ?string $formula = null,
        public Visibility $visibility = Visibility::Public,
        public ?string $permission = null,
        public ?string $section = null,
        public ?string $removedIn = null,
        public ?Condition $shownWhen = null,
    ) {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $key) || \in_array($key, self::RESERVED_KEYS, true)) {
            throw InvalidDefinition::because('A key is lowercase letters, digits and "_", from a letter, 63 characters at most, and no word of the formula language.', $key);
        }

        $this->checkLabel($label, 'label', $key);

        if (null !== $section) {
            $this->checkLabel($section, 'section', $key);
        }

        if (null !== $removedIn) {
            $this->checkLabel($removedIn, 'version', $key);
        }

        $this->checkVisibility();
        $this->checkChoices();
        $this->checkBounds();

        if (2 !== $scale && FieldType::Decimal !== $type && FieldType::Formula !== $type) {
            throw InvalidDefinition::because('Only a decimal or formula field has a scale.', $key);
        }

        if ($scale < 0 || $scale > self::MAX_SCALE) {
            throw InvalidDefinition::because(\sprintf('A scale goes from 0 to %d.', self::MAX_SCALE), $key);
        }

        $this->formula = $this->parseFormula($formula);
        $this->default = $this->normalizeDefault($default);
    }

    /**
     * The most characters a text field accepts: its `max`, else 255 for a text and 65,535 for a long text.
     */
    public function maxLength(): int
    {
        if (\is_int($this->max)) {
            return $this->max;
        }

        return FieldType::Text === $this->type ? self::TEXT_LENGTH : self::LONG_TEXT_LENGTH;
    }

    /**
     * Whether the field is on its way out: a version that removes it is named.
     */
    public function isDeprecated(): bool
    {
        return null !== $this->removedIn;
    }

    /**
     * The same field, no longer required: see FieldSet::optional().
     */
    public function optional(): self
    {
        return clone($this, ['required' => false]);
    }

    private function checkLabel(string $label, string $what, string $key): void
    {
        if ('' === trim($label) || !mb_check_encoding($label, 'UTF-8') || mb_strlen($label, 'UTF-8') > self::MAX_LABEL) {
            throw InvalidDefinition::because(\sprintf('A %s is UTF-8 text of 1 to %d characters.', $what, self::MAX_LABEL), $key);
        }
    }

    private function checkVisibility(): void
    {
        if (Visibility::Restricted !== $this->visibility) {
            if (null !== $this->permission) {
                throw InvalidDefinition::because('Only a restricted field names a permission.', $this->key);
            }

            return;
        }

        if (null === $this->permission || '' === trim($this->permission) || \strlen($this->permission) > self::MAX_LABEL) {
            throw InvalidDefinition::because(\sprintf('A restricted field names its permission, 1 to %d bytes.', self::MAX_LABEL), $this->key);
        }
    }

    private function checkChoices(): void
    {
        $hasChoices = FieldType::Choice === $this->type || FieldType::MultiChoice === $this->type;

        if (!$hasChoices) {
            if ([] !== $this->choices) {
                throw InvalidDefinition::because('Only a choice or multiple-choice field has choices.', $this->key);
            }

            return;
        }

        if ([] === $this->choices || \count($this->choices) > self::MAX_CHOICES) {
            throw InvalidDefinition::because(\sprintf('A choice field has from 1 to %d choices.', self::MAX_CHOICES), $this->key);
        }

        $seen = [];

        foreach ($this->choices as $choice) {
            if ('' === $choice || !mb_check_encoding($choice, 'UTF-8') || mb_strlen($choice, 'UTF-8') > self::MAX_LABEL) {
                throw InvalidDefinition::because(\sprintf('A choice is UTF-8 text of 1 to %d characters.', self::MAX_LABEL), $this->key);
            }

            if (isset($seen[$choice])) {
                throw InvalidDefinition::because(\sprintf('The choice "%s" is given twice.', $choice), $this->key);
            }

            $seen[$choice] = true;
        }
    }

    private function checkBounds(): void
    {
        if (null === $this->min && null === $this->max) {
            return;
        }

        match ($this->type) {
            FieldType::Text, FieldType::LongText, FieldType::MultiChoice => $this->checkCounts(),
            FieldType::Integer, FieldType::Decimal => $this->checkNumbers(),
            FieldType::Date => $this->checkDates(),
            default => throw InvalidDefinition::because(\sprintf('A %s field has no bounds.', $this->type->value), $this->key),
        };
    }

    private function checkCounts(): void
    {
        $ceiling = match ($this->type) {
            FieldType::Text => self::MAX_TEXT_LENGTH,
            FieldType::LongText => self::MAX_LONG_TEXT_LENGTH,
            default => \count($this->choices),
        };

        foreach ([$this->min, $this->max] as $bound) {
            if (null !== $bound && (!\is_int($bound) || $bound < 0 || $bound > $ceiling)) {
                throw InvalidDefinition::because(\sprintf('The bounds of a %s field are whole numbers from 0 to %d.', $this->type->value, $ceiling), $this->key);
            }
        }

        if (0 === $this->max) {
            throw InvalidDefinition::because('A maximum of 0 would refuse every value.', $this->key);
        }

        $this->checkOrder($this->min, $this->max);
    }

    private function checkNumbers(): void
    {
        foreach ([$this->min, $this->max] as $bound) {
            if (null !== $bound && !\is_int($bound) && (!\is_float($bound) || !is_finite($bound))) {
                throw InvalidDefinition::because('The bounds of a number field are finite numbers.', $this->key);
            }
        }

        $this->checkOrder($this->min, $this->max);
    }

    private function checkDates(): void
    {
        foreach ([$this->min, $this->max] as $bound) {
            if (null !== $bound && (!\is_string($bound) || !Normalizer::isDate($bound))) {
                throw InvalidDefinition::because('The bounds of a date field are YYYY-MM-DD dates.', $this->key);
            }
        }

        if (\is_string($this->min) && \is_string($this->max) && strcmp($this->min, $this->max) > 0) {
            throw InvalidDefinition::because('The minimum comes after the maximum.', $this->key);
        }
    }

    private function checkOrder(int|float|string|null $min, int|float|string|null $max): void
    {
        if (null !== $min && null !== $max && $min > $max) {
            throw InvalidDefinition::because('The minimum is above the maximum.', $this->key);
        }
    }

    private function parseFormula(?string $formula): ?Formula
    {
        if (FieldType::Formula !== $this->type) {
            if (null !== $formula) {
                throw InvalidDefinition::because('Only a formula field has a formula.', $this->key);
            }

            return null;
        }

        if (null === $formula) {
            throw InvalidDefinition::because('A formula field needs its formula.', $this->key);
        }

        if ($this->required) {
            throw InvalidDefinition::because('A formula field is computed: it is never required.', $this->key);
        }

        if (Visibility::Secret === $this->visibility) {
            throw InvalidDefinition::because('A formula field is computed from other fields: it is never secret.', $this->key);
        }

        try {
            return Formula::parse($formula);
        } catch (InvalidFormula $invalidFormula) {
            throw InvalidDefinition::because('The formula does not parse: '.$invalidFormula->getMessage(), $this->key, null, $invalidFormula);
        }
    }

    /**
     * @return int|string|bool|list<string>|null
     */
    private function normalizeDefault(mixed $default): int|string|bool|array|null
    {
        if (null === $default || '' === $default || [] === $default) {
            return null;
        }

        if (FieldType::Formula === $this->type || Visibility::Secret === $this->visibility) {
            throw InvalidDefinition::because('A formula or secret field has no default.', $this->key);
        }

        [$value, $violation] = Normalizer::normalize($this, $default);

        if (null !== $violation) {
            throw InvalidDefinition::because(\sprintf('The default is refused (%s).', $violation->code->value), $this->key);
        }

        return $value;
    }
}
