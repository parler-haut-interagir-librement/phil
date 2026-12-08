<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Support;

use DateTimeImmutable;
use Phil\ImportWizard\Contract\CurrentValues;
use Phil\ImportWizard\Contract\KeyLookup;
use Phil\ImportWizard\Plan\NaturalKey;

/**
 * A lookup that holds the values of its records and remembers every key it was asked for their values.
 */
final class RecordedValues implements KeyLookup, CurrentValues
{
    /** @var list<array{string, list<string>}> */
    public array $asked = [];

    /**
     * @param array<string, array<string, array<string, string|int|bool|DateTimeImmutable|null>>> $records the values of each record, by type then key text
     * @param list<string>                                                                        $silent  the key texts whose values it does not give
     * @param array<string, array<string, string|int|bool|DateTimeImmutable|null>>                $extra   values it gives for keys it was not asked for
     */
    public function __construct(
        private readonly array $records,
        private readonly array $silent = [],
        private readonly array $extra = [],
    ) {
    }

    public function existing(string $type, array $keys): array
    {
        return array_values(array_filter($keys, fn (NaturalKey $key): bool => isset($this->records[$type][$key->toString()])));
    }

    public function current(string $type, array $keys): array
    {
        $texts = array_map(static fn (NaturalKey $key): string => $key->toString(), $keys);
        $this->asked[] = [$type, $texts];
        $values = $this->extra;

        foreach ($texts as $text) {
            if (!\in_array($text, $this->silent, true)) {
                $values[$text] = $this->records[$type][$text];
            }
        }

        return $values;
    }
}
