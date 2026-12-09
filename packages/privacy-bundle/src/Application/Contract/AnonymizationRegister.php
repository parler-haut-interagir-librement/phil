<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Contract;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;

/**
 * The register of anonymizations (section 9 of the Québec *Regulation respecting the anonymization of personal
 * information*): one line per set of information the organisation anonymized, updated at each reassessment.
 */
interface AnonymizationRegister
{
    /**
     * Writes the line, replacing the one of the same identifier.
     */
    public function save(AnonymizationEntry $entry): void;

    public function find(string $id): ?AnonymizationEntry;

    /**
     * @return list<AnonymizationEntry> the oldest line first
     */
    public function all(): array;

    /**
     * The lines whose next reassessment falls on `$moment` or before, the most overdue first.
     *
     * @return list<AnonymizationEntry>
     */
    public function dueBy(DateTimeImmutable $moment): array;
}
