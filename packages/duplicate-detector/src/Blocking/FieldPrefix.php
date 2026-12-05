<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Blocking;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Normalizer\NormalizerInterface;
use Phil\DuplicateDetector\Record;

/**
 * The first characters of the normalized value of a field as the key: the first three letters of a family name, the
 * first three characters of a Canadian postal code.
 */
final readonly class FieldPrefix implements BlockingKeyInterface
{
    private FieldValue $value;

    /**
     * @param int                       $length      1 to 32 characters
     * @param list<NormalizerInterface> $normalizers
     */
    public function __construct(
        public string $field,
        public int $length,
        array $normalizers = [],
    ) {
        if ($length < 1 || $length > 32) {
            throw InvalidConfiguration::because(\sprintf('a blocking prefix is 1 to 32 characters; got %d', $length));
        }

        $this->value = new FieldValue($field, $normalizers);
    }

    public function keys(Record $record): array
    {
        return array_map(fn (string $value): string => mb_substr($value, 0, $this->length, 'UTF-8'), $this->value->keys($record));
    }
}
