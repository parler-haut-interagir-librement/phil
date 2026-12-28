<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Infrastructure\Memory;

use Override;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;

/**
 * The records in memory, for tests and scripts: they are lost at the end of the process, which proof must not be.
 */
final class InMemoryConsentStore implements ConsentStoreInterface
{
    /**
     * @var array<string, list<ConsentRecord>>
     */
    private array $records = [];

    #[Override]
    public function add(ConsentRecord $record): void
    {
        $this->records[$record->phone][] = $record;
    }

    #[Override]
    public function latest(string $phone): ?ConsentRecord
    {
        $records = $this->records[$phone] ?? [];

        return [] === $records ? null : array_last($records);
    }

    #[Override]
    public function holds(string $phone, string $messageDigest): bool
    {
        return array_any($this->records[$phone] ?? [], static fn (ConsentRecord $record): bool => $record->messageDigest === $messageDigest);
    }

    #[Override]
    public function history(string $phone): array
    {
        return $this->records[$phone] ?? [];
    }

    public function reset(): void
    {
        $this->records = [];
    }
}
