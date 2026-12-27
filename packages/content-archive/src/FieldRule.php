<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Identifier;

/**
 * What one field of a kind of content must hold: its type, whether it is required, the values it may take and the
 * longest text. A field that is null counts as absent.
 */
final readonly class FieldRule
{
    public const int MAX_LENGTH = 1_000_000;

    /**
     * @param list<string>|null $choices   the only texts accepted, for a text or each text of a list
     * @param int               $maxLength the longest text, in characters
     */
    public function __construct(
        public string $name,
        public FieldType $type = FieldType::Text,
        public bool $required = false,
        public ?array $choices = null,
        public int $maxLength = self::MAX_LENGTH,
    ) {
        try {
            Identifier::field($name);
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidConfiguration::because($invalidTransfer->getMessage());
        }

        if ($maxLength < 1 || $maxLength > self::MAX_LENGTH) {
            throw InvalidConfiguration::because(\sprintf('The longest text of a field is 1 to %d characters.', self::MAX_LENGTH));
        }

        if ([] === $choices || (null !== $choices && !\in_array($type, [FieldType::Text, FieldType::TextList], true))) {
            throw InvalidConfiguration::because('Choices are one text or more, for a field of text or a list of texts.');
        }
    }

    /**
     * What is wrong with the value, or null.
     */
    public function problemOf(mixed $value): ?string
    {
        if (null === $value) {
            return $this->required ? \sprintf('The field "%s" is required.', $this->name) : null;
        }

        if (!$this->type->accepts($value)) {
            return \sprintf('The field "%s" is not of the type "%s"%s.', $this->name, $this->type->value, self::shown($value));
        }

        if (FieldType::Text !== $this->type && FieldType::TextList !== $this->type) {
            return null;
        }

        foreach ((array) $value as $text) {
            if (!\is_string($text)) {
                continue;
            }

            if (null !== $this->choices && !\in_array($text, $this->choices, true)) {
                return \sprintf('The field "%s" does not take this value%s.', $this->name, self::shown($text));
            }

            if (mb_strlen($text, 'UTF-8') > $this->maxLength) {
                return \sprintf('The field "%s" is longer than %d characters.', $this->name, $this->maxLength);
            }
        }

        return $this->required && ('' === $value || [] === $value) ? \sprintf('The field "%s" is required.', $this->name) : null;
    }

    private static function shown(mixed $value): string
    {
        return \is_scalar($value) ? \sprintf(': "%s"', mb_strimwidth(\is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, 0, 80, '…', 'UTF-8')) : '';
    }
}
