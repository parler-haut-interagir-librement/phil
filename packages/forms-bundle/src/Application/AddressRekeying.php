<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application;

use Phil\FormsBundle\Domain\Contract\AddressDigests;
use Phil\FormsBundle\Domain\Exception\UnreadableValue;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Subject\EmailDigester;
use Phil\FormsBundle\Domain\Subject\PreviousEmailDigests;

/**
 * Recomputes under the current key the digests kept under the previous ones, from the address the entry holds.
 *
 * The address is the value whose digest under a known key is the one kept, never the one the form's designated field
 * holds now: a form that designates another field since would give the entry to someone else.
 */
final readonly class AddressRekeying
{
    public function __construct(
        private AddressDigests $entries,
        private EmailDigester $digester,
        private SealedValues $values,
    ) {
    }

    /**
     * @return array{current: int, recomputed: int, left: int} the entries already under the current key, those
     *                                                         recomputed — or to recompute, without `$write` —, and
     *                                                         those no known key explains
     */
    public function rekey(bool $write): array
    {
        $counts = ['current' => 0, 'recomputed' => 0, 'left' => 0];

        foreach ($this->entries->entriesWithDigest() as $entry) {
            $digest = $this->digest($entry);

            if (null !== $digest && $digest !== $entry->emailDigest && $write) {
                $this->entries->replaceDigest($entry, $digest);
            }

            ++$counts[match ($digest) {
                null => 'left',
                $entry->emailDigest => 'current',
                default => 'recomputed',
            }];
        }

        return $counts;
    }

    /**
     * The digest under the current key of the address the entry was kept under; null when no value explains it.
     */
    private function digest(Entry $entry): ?string
    {
        $digest = $this->among($entry->values, $entry->emailDigest);

        if (null !== $digest || [] === $entry->sealed) {
            return $digest;
        }

        try {
            return $this->among($this->values->reveal($entry), $entry->emailDigest);
        } catch (UnreadableValue) {
            return null;
        }
    }

    /**
     * @param array<string, string|bool|null> $values
     */
    private function among(array $values, ?string $kept): ?string
    {
        foreach ($values as $value) {
            if (!\is_string($value)) {
                continue;
            }

            $digest = $this->digester->digest($value);
            $previous = $this->digester instanceof PreviousEmailDigests ? $this->digester->previous($value) : [];

            if (\in_array($kept, [$digest, ...$previous], true)) {
                return $digest;
            }
        }

        return null;
    }
}
