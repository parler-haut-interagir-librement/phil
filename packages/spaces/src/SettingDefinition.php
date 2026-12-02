<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidSetting;

/**
 * A setting a module offers each space, with its type, its bounds and the default a space gets until it sets one.
 *
 * Built by boolean(), integer(), text() or choice(); the default is checked against the bounds once, here.
 */
final readonly class SettingDefinition
{
    public const int MAX_TEXT_LENGTH = 10_000;

    public const int MAX_CHOICES = 64;

    public const int MAX_INTEGER = 1_000_000_000;

    /**
     * @param list<string> $choices
     */
    private function __construct(
        public string $name,
        public SettingType $type,
        public bool|int|string $default,
        public int $min = 0,
        public int $max = 0,
        public int $maxLength = 0,
        public array $choices = [],
    ) {
    }

    public static function boolean(string $name, bool $default): self
    {
        return new self(Identifier::definitionName($name, 'setting'), SettingType::Boolean, $default);
    }

    public static function integer(string $name, int $default, int $min, int $max): self
    {
        $name = Identifier::definitionName($name, 'setting');

        if ($min > $max || $min < -self::MAX_INTEGER || $max > self::MAX_INTEGER) {
            throw InvalidModule::because(\sprintf('The setting "%s" has bounds %d to %d: the minimum is at most the maximum, both within ±%d.', $name, $min, $max, self::MAX_INTEGER));
        }

        if ($default < $min || $default > $max) {
            throw InvalidModule::because(\sprintf('The default %d of the setting "%s" is outside its bounds %d to %d.', $default, $name, $min, $max));
        }

        return new self($name, SettingType::Integer, $default, $min, $max);
    }

    public static function text(string $name, string $default, int $maxLength): self
    {
        $name = Identifier::definitionName($name, 'setting');

        if ($maxLength < 1 || $maxLength > self::MAX_TEXT_LENGTH) {
            throw InvalidModule::because(\sprintf('The setting "%s" has a maximum length of %d: it is 1 to %d characters.', $name, $maxLength, self::MAX_TEXT_LENGTH));
        }

        if (!self::isText($default, $maxLength)) {
            throw InvalidModule::because(\sprintf('The default of the setting "%s" is not UTF-8 of at most %d characters.', $name, $maxLength));
        }

        return new self($name, SettingType::Text, $default, maxLength: $maxLength);
    }

    /**
     * @param list<string> $choices
     */
    public static function choice(string $name, string $default, array $choices): self
    {
        $name = Identifier::definitionName($name, 'setting');

        if ([] === $choices || \count($choices) > self::MAX_CHOICES) {
            throw InvalidModule::because(\sprintf('The setting "%s" offers 1 to %d choices.', $name, self::MAX_CHOICES));
        }

        foreach ($choices as $choice) {
            Identifier::definitionName($choice, 'choice');
        }

        if (\count(array_unique($choices)) !== \count($choices)) {
            throw InvalidModule::because(\sprintf('The setting "%s" offers a choice twice.', $name));
        }

        if (!\in_array($default, $choices, true)) {
            throw InvalidModule::because(\sprintf('The default "%s" of the setting "%s" is not one of its choices.', Identifier::excerpt($default), $name));
        }

        return new self($name, SettingType::Choice, $default, choices: $choices);
    }

    /**
     * The value checked against the type and the bounds; an integer given as a string of digits, as a form sends it,
     * is read as an integer, and "1", "0", "true" and "false" as a boolean.
     */
    public function check(mixed $value): bool|int|string
    {
        return match ($this->type) {
            SettingType::Boolean => $this->checkBoolean($value),
            SettingType::Integer => $this->checkInteger($value),
            SettingType::Text => $this->checkText($value),
            SettingType::Choice => $this->checkChoice($value),
        };
    }

    private function checkBoolean(mixed $value): bool
    {
        return match ($value) {
            true, 'true', '1', 1 => true,
            false, 'false', '0', 0 => false,
            default => throw InvalidSetting::because(\sprintf('The setting "%s" is a yes or no.', $this->name)),
        };
    }

    private function checkInteger(mixed $value): int
    {
        if (\is_string($value) && 1 === preg_match('/^-?(0|[1-9][0-9]{0,9})$/D', $value)) {
            $value = (int) $value;
        }

        if (!\is_int($value) || $value < $this->min || $value > $this->max) {
            throw InvalidSetting::because(\sprintf('The setting "%s" is a whole number from %d to %d.', $this->name, $this->min, $this->max));
        }

        return $value;
    }

    private function checkText(mixed $value): string
    {
        if (!\is_string($value) || !self::isText($value, $this->maxLength)) {
            throw InvalidSetting::because(\sprintf('The setting "%s" is a UTF-8 text of at most %d characters.', $this->name, $this->maxLength));
        }

        return $value;
    }

    private function checkChoice(mixed $value): string
    {
        if (!\is_string($value) || !\in_array($value, $this->choices, true)) {
            throw InvalidSetting::because(\sprintf('The setting "%s" is one of: %s.', $this->name, implode(', ', $this->choices)));
        }

        return $value;
    }

    private static function isText(string $value, int $maxLength): bool
    {
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $maxLength;
    }
}
