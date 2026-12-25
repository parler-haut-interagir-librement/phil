<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Memory;

use Override;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The sealed needs kept for the life of the process, for the tests.
 */
final class InMemoryAccessNeedsStore implements AccessNeedsStore
{
    /** @var array<string, array<array-key, string>> */
    private array $sealed = [];

    #[Override]
    public function put(InfoKey $key, string $participant, string $sealed): void
    {
        $this->sealed[$key->value][$participant] = $sealed;
    }

    #[Override]
    public function get(InfoKey $key, string $participant): ?string
    {
        return $this->sealed[$key->value][$participant] ?? null;
    }

    #[Override]
    public function remove(InfoKey $key, string $participant): void
    {
        unset($this->sealed[$key->value][$participant]);
    }

    #[Override]
    public function all(InfoKey $key): array
    {
        $sealed = $this->sealed[$key->value] ?? [];
        ksort($sealed, \SORT_STRING);

        return $sealed;
    }

    #[Override]
    public function ofParticipant(string $participant): array
    {
        $sealed = [];

        foreach ($this->sealed as $key => $needs) {
            if (isset($needs[$participant])) {
                $sealed[$key] = $needs[$participant];
            }
        }

        ksort($sealed, \SORT_STRING);

        return $sealed;
    }
}
