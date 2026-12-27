<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\Reputation\Entry;
use Phil\Reputation\EntryType;
use Phil\Reputation\Exception\ReputationExceptionInterface;
use Phil\Reputation\Identifier;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Doctrine\ReputationTables;

/**
 * The ledger's part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier.
 *
 * The export gives what the member received, without naming who gave it, and what they gave, without naming who received
 * it; of the corrections they made as a moderator, only the points and the date, the reason speaking of someone else. The
 * erasure deletes the member's ledger and everything they gave — the reputation of those they had recognized falls by as
 * much —, and their corrections name `[erased]`. Running it again changes nothing more.
 */
final readonly class ReputationPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'reputation';

    public function __construct(
        private DbalReputationStore $store,
        private Recognitions $recognitions,
        private string $prefix = ReputationTables::DEFAULT_PREFIX,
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
        $member = $this->member($subject);

        if (null === $member) {
            return [];
        }

        return array_filter([
            'received' => array_map(static fn (Entry $entry): array => [
                'type' => $entry->type->value,
                'kind' => $entry->kind,
                'subject' => $entry->subject,
                'points' => $entry->points,
                'annulled' => $entry->annulled,
                'reason' => $entry->reason,
                'at' => $entry->at->format(DateTimeInterface::ATOM),
            ], $this->store->entriesOf($member)),
            'given' => array_map(static fn (Entry $entry): array => [
                'type' => $entry->type->value,
                'kind' => $entry->kind,
                'subject' => $entry->subject,
                'points' => EntryType::NotHelpful === $entry->type ? null : $entry->points,
                'annulled' => $entry->annulled,
                'at' => $entry->at->format(DateTimeInterface::ATOM),
            ], $this->store->givenBy($member)),
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if (null !== $member) {
            // First, since a listener in error stops the erasure after the ledger is forgotten.
            $this->store->redactCorrector($member);
            $this->recognitions->forget($member);
        }

        $table = ReputationTables::entries($this->prefix);

        return ErasureReport::of(self::MODULE, [
            $table => ErasureEffect::Deleted,
            $table.'.given_by' => ErasureEffect::Redacted,
        ]);
    }

    /**
     * The member a subject names, or null for an identifier no member can have.
     */
    private function member(DataSubject $subject): ?string
    {
        try {
            return Identifier::member($subject->value);
        } catch (ReputationExceptionInterface) {
            return null;
        }
    }
}
