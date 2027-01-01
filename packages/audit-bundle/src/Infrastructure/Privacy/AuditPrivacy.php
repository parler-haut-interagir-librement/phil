<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Privacy;

use Override;
use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\Contract\PersonalValueEraser;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Domain\Contract\AuditLogReader;
use Phil\AuditBundle\Domain\Read\AuditQuery;
use Phil\AuditBundle\Domain\Read\Order;
use Phil\AuditBundle\Infrastructure\Doctrine\AuditTable;
use Phil\Ddd\Exception\InvalidValue;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The trail's part of an access or erasure request, the data subject being the account the rows name: the export gives
 * what the person did, and what was done to their account without saying by whom, never a payload. The erasure calls
 * the application's `PersonalValueEraser`; the rows, sealed by their hash, stay with the identifier of the account.
 */
final readonly class AuditPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'audit';

    /** Without a tenant scope: a request covers every site, whichever it is made on. */
    private AuditLog $log;

    public function __construct(
        AuditLogReader $reader,
        private string $accountType,
        private ?PersonalValueEraser $values = null,
    ) {
        $this->log = new AuditLog($reader);
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        try {
            $acts = AuditQuery::all()->byActor($subject->value)->ordered(Order::OldestFirst);
            $about = AuditQuery::historyOf(Subject::of($this->accountType, $subject->value));
        } catch (InvalidValue) {
            // No row can name it.
            return [];
        }

        return array_filter([
            'acts' => $this->entries($acts, static fn (AuditRow $row): array => [
                'recorded_at' => $row->instant(),
                'action' => $row->facts->action,
                'subject_type' => $row->facts->subject?->type,
                'subject_id' => $row->facts->subject?->id,
            ]),
            'about' => $this->entries($about, static fn (AuditRow $row): array => [
                'recorded_at' => $row->instant(),
                'action' => $row->facts->action,
            ]),
        ], static fn (array $entries): bool => [] !== $entries);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->values?->forget($subject->value);

        return ErasureReport::of(self::MODULE, [
            AuditTable::NAME => $this->values instanceof PersonalValueEraser ? ErasureEffect::Redacted : ErasureEffect::Survives,
        ]);
    }

    /**
     * @param callable(AuditRow): array<string, ?string> $entry
     *
     * @return list<array<string, ?string>>
     */
    private function entries(AuditQuery $query, callable $entry): array
    {
        $entries = [];

        foreach ($this->log->each($query) as $row) {
            $entries[] = $entry($row);
        }

        return $entries;
    }
}
