<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Blocking;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Normalizer\NormalizerInterface;
use Phil\DuplicateDetector\Record;

/**
 * The normalized value of a field as the key: the records of one postal code, one birth date, one e-mail address.
 */
final readonly class FieldValue implements BlockingKeyInterface
{
    /**
     * @param list<NormalizerInterface> $normalizers
     */
    public function __construct(
        public string $field,
        public array $normalizers = [],
    ) {
        if (!Record::isFieldName($field)) {
            throw InvalidConfiguration::because(\sprintf('a blocking key names a field of 1 to 64 ASCII letters, digits, "_", "." or "-", starting with a letter; got "%s"', $field));
        }
    }

    public function keys(Record $record): array
    {
        $value = $record->value($this->field);

        if (null === $value) {
            return [];
        }

        foreach ($this->normalizers as $normalizer) {
            $value = $normalizer->normalize($value);
        }

        return '' === trim($value) ? [] : [$value];
    }
}
