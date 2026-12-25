<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Privacy;

use Override;
use Phil\ElectionsBundle\Application\ElectionMaintenance;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Infrastructure\Doctrine\ElectionTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The elections' part of an access or erasure request, the data subject being the member: the export gives the
 * elections they created, their candidacies and their decisions; the erasure gives all three to the stand-in. The
 * ballots are phil/poll-bundle's. A subject that cannot be a member has nothing here. Run twice, it reports the same.
 */
final readonly class ElectionsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'elections';

    public function __construct(
        private ElectionMaintenance $maintenance,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        return $this->isMember($subject)
            ? array_filter($this->maintenance->export($subject->value), static fn (array $rows): bool => [] !== $rows)
            : [];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        if ($this->isMember($subject)) {
            $this->maintenance->forget($subject->value);
        }

        return ErasureReport::of(self::MODULE, [
            ElectionTables::ELECTIONS.'.created_by' => ErasureEffect::Pseudonymised,
            ElectionTables::CANDIDACIES => ErasureEffect::Pseudonymised,
            ElectionTables::DECISIONS.'.actor' => ErasureEffect::Pseudonymised,
        ]);
    }

    /**
     * Checked apart from the erasure, whose own `InvalidElection` — a stand-in that is not a member — must be seen.
     */
    private function isMember(DataSubject $subject): bool
    {
        try {
            Identifier::member($subject->value);
        } catch (InvalidElection) {
            return false;
        }

        return true;
    }
}
