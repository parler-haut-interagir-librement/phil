<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Domain\Repository;

use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;

/**
 * Where the assessments and the accommodations of their people are kept.
 */
interface AssessmentRepository
{
    public function find(string $id): ?Assessment;

    public function save(Assessment $assessment): void;

    /**
     * @return list<Assessment> by identifier
     */
    public function all(): array;

    public function accommodation(string $assessment, string $person): ?Accommodation;

    public function saveAccommodation(string $assessment, Accommodation $accommodation): void;

    /**
     * @return list<Accommodation> by person
     */
    public function accommodations(string $assessment): array;

    /**
     * Every accommodation of a person, by assessment, for the export of their data.
     *
     * @return array<string, Accommodation>
     */
    public function accommodationsOf(string $person): array;

    public function eraseAccommodationsOf(string $person): void;
}
