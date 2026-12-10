<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\EmailAddress;

/**
 * The ledger of consents in memory, for tests and for applications that keep it elsewhere and fill it per request.
 */
final class InMemoryConsentLedger implements ConsentLedger
{
    /** @var array<string, non-empty-list<ConsentRecord>> */
    private array $records = [];

    #[Override]
    public function add(ConsentRecord $record): void
    {
        $this->records[$record->address->value][] = $record;
    }

    #[Override]
    public function forget(EmailAddress $address): void
    {
        unset($this->records[$address->value]);
    }

    #[Override]
    public function withdrawnBefore(DateTimeImmutable $before, int $limit): array
    {
        $withdrawn = [];

        foreach ($this->records as $records) {
            $last = array_last($records);

            if (!$last->given && $last->at < $before) {
                $withdrawn[] = $last;
            }
        }

        usort($withdrawn, static fn (ConsentRecord $a, ConsentRecord $b): int => $a->at <=> $b->at);

        return array_map(static fn (ConsentRecord $last): EmailAddress => $last->address, \array_slice($withdrawn, 0, $limit));
    }

    #[Override]
    public function latest(EmailAddress $address): ?ConsentRecord
    {
        $records = $this->records[$address->value] ?? [];

        return [] === $records ? null : array_last($records);
    }

    #[Override]
    public function history(EmailAddress $address): array
    {
        return $this->records[$address->value] ?? [];
    }

    /**
     * Forgets everything, between two requests of a long-running worker.
     */
    public function reset(): void
    {
        $this->records = [];
    }
}
