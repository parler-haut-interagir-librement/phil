<?php

declare(strict_types=1);

namespace Phil\QrAttendance;

use Phil\QrAttendance\Exception\InvalidQrAttendance;

/**
 * The name of a key, written in every code it signs so that the verifier picks the key to check it with: a key is
 * replaced by a new one under another name while the codes of the old one stay valid for as long as the verifier keeps
 * it.
 *
 * Lowercase ASCII letters and digits, 1 to {@see self::MAX_LENGTH} characters.
 */
final readonly class KeyId
{
    public const int MAX_LENGTH = 16;

    private const string PATTERN = '/^[a-z0-9]{1,16}$/D';

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidQrAttendance
     */
    public static function of(string $value): self
    {
        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidQrAttendance::because(\sprintf('A key identifier is 1 to %d lowercase letters or digits.', self::MAX_LENGTH));
        }

        return new self($value);
    }
}
