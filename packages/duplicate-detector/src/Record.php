<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Exception\InvalidRecord;

/**
 * One record as the detector reads it: the identifier the application gives it and its fields, each a UTF-8 text or
 * null. The application builds it from its own entity, with only the fields its rules name.
 *
 * A field someone emptied on purpose, an address withdrawn for instance, is named in `$cleared`: a merge does not fill it
 * again with the value of another record, as it does for a field merely missing.
 */
final readonly class Record
{
    /**
     * @param array<string, string|null> $fields
     * @param list<string>               $cleared the fields emptied on purpose, null, blank or left out of `$fields`
     */
    public function __construct(
        public string $id,
        public array $fields,
        public array $cleared = [],
    ) {
        if ('' === $id || \strlen($id) > 255 || !mb_check_encoding($id, 'UTF-8') || 1 === preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw InvalidRecord::because('a record identifier is 1 to 255 bytes of UTF-8 without control characters');
        }

        foreach ([...array_keys($fields), ...$cleared] as $name) {
            if (!self::isFieldName($name)) {
                throw InvalidRecord::because(\sprintf('a field name is 1 to 64 ASCII letters, digits, "_", "." or "-", starting with a letter; got "%s"', $name));
            }
        }

        foreach ($cleared as $name) {
            if ('' !== trim($fields[$name] ?? '')) {
                throw InvalidRecord::because(\sprintf('the field "%s" of the record "%s" is said to be emptied, and has a value', $name, $id));
            }
        }

        foreach ($fields as $name => $value) {
            if (null !== $value && !mb_check_encoding($value, 'UTF-8')) {
                throw InvalidRecord::because(\sprintf('the field "%s" of the record "%s" is not UTF-8', $name, $id));
            }
        }
    }

    /**
     * The value of a field, null when the record does not have it.
     */
    public function value(string $field): ?string
    {
        return $this->fields[$field] ?? null;
    }

    /**
     * Whether the field was emptied on purpose, rather than never filled.
     */
    public function isCleared(string $field): bool
    {
        return \in_array($field, $this->cleared, true);
    }

    /**
     * Whether a field name is 1 to 64 ASCII letters, digits, `_`, `.` or `-`, starting with a letter: never a number,
     * which PHP would turn into an integer key.
     */
    public static function isFieldName(int|string $name): bool
    {
        return \is_string($name) && 1 === preg_match('/\A[A-Za-z][A-Za-z0-9_.-]{0,63}\z/', $name);
    }
}
