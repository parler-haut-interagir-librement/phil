<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Profile;

use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\InvalidProfile;
use Phil\ImportWizard\Source\PivotedRowSource;

/**
 * A file with one row per record and one column per group and field — `Québec_stock`, `Lévis_reserved` — read as one
 * row per record and group: the header is split at the last separator into the group and the field, the group goes
 * under the key header, each field under its own. Kept in the profile, so that the next file of the supplier is read
 * the same way, whatever the order of its columns.
 */
final readonly class Pivot
{
    private const int MAX_FIELDS = 64;

    /**
     * @param string       $header the header of the group, mapped like any other
     * @param list<string> $fields the fields after the separator, 1 to 64, matched folded, written as given here
     */
    public function __construct(
        public string $header,
        public array $fields,
        public string $separator = '_',
    ) {
        if ('' === HeaderName::fold($header) || '' === $separator) {
            throw InvalidProfile::because('A pivot needs a header with a letter or a digit, and a separator.');
        }

        $folded = array_map(HeaderName::fold(...), [$header, ...$fields]);

        if ([] === $fields || \count($fields) > self::MAX_FIELDS || \in_array('', $folded, true) || \count(array_unique($folded)) !== \count($folded)) {
            throw InvalidProfile::because('A pivot has 1 to 64 fields, each with a letter or a digit, distinct from each other and from its header.');
        }
    }

    public function apply(RowSource $source): PivotedRowSource
    {
        return new PivotedRowSource($source, $this);
    }

    /**
     * @return array{header: string, fields: list<string>, separator: string}
     */
    public function toArray(): array
    {
        return ['header' => $this->header, 'fields' => $this->fields, 'separator' => $this->separator];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data, string $path = 'pivot'): self
    {
        return new self(ProfileData::string($data, 'header', $path), ProfileData::strings($data, 'fields', $path), ProfileData::string($data, 'separator', $path));
    }
}
