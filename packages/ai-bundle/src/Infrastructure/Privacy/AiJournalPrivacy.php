<?php

declare(strict_types=1);

namespace Phil\AiBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Phil\AiBundle\Application\Quota;
use Phil\AiBundle\Domain\Model\JournalEntry;
use Phil\AiBundle\Domain\Repository\JournalRepository;
use Phil\AiBundle\Domain\ValueObject\Subject;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\UsageMeter\Usage;

/**
 * The part of the journal and of the quota in an access or erasure request of `phil/privacy-bundle`, the data subject
 * being the subject the tasks were charged to.
 *
 * The export lists each task — kind, what it asked for, platform, model, whose key, outcome, tokens, cost, when, how
 * long, decision —, which is all the journal holds, never a prompt nor an answer, and what the subject used of its
 * quota in the current windows. An entry the journal hands out for another subject, under a collation that folds case,
 * is never exported.
 *
 * The erasure deletes the subject's entries, and a second erasure finds nothing left. Of the counters, it keeps those of
 * the current windows until they end, and says so: a request does not tell whether the account stays open, and must not
 * give it its quota back.
 */
final readonly class AiJournalPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'ai';

    /** The counters of the quota, in an erasure report: `phil/usage-meter` keeps them where the application says. */
    public const string COUNTERS = 'usage_meter';

    public function __construct(
        private JournalRepository $journal,
        private ?Quota $quota = null,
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
        $charged = Subject::fromString($subject->value);
        $entries = array_filter($this->journal->ofSubject($charged, new DateTimeImmutable('@0'), new DateTimeImmutable('9999-12-31 23:59:59 UTC')), static fn (JournalEntry $entry): bool => $entry->isOf($charged));

        $tasks = array_map(static fn (JournalEntry $entry): array => [
            'id' => $entry->id(),
            'kind' => $entry->kind()->value,
            'output' => $entry->output()->value,
            'platform' => $entry->platform(),
            'model' => $entry->model(),
            'key' => $entry->keySource()->value,
            'outcome' => $entry->outcome()->value,
            'input_tokens' => $entry->tokens()->input,
            'output_tokens' => $entry->tokens()->output,
            'cost_micros' => $entry->cost()->micros,
            'currency' => $entry->cost()->currency,
            'started_at' => $entry->startedAt()->format(DateTimeInterface::ATOM),
            'duration_ms' => $entry->durationMs(),
            'decision' => $entry->decision()->value,
            'decided_at' => $entry->decidedAt()?->format(DateTimeInterface::ATOM),
        ], array_values($entries));
        $quotas = array_map(static fn (Usage $usage): array => [
            'meter' => $usage->meter,
            'used' => $usage->used,
            'from' => $usage->start->format(DateTimeInterface::ATOM),
            'until' => $usage->resetsAt->format(DateTimeInterface::ATOM),
        ], $this->quota?->usages($charged) ?? []);

        return array_filter(['tasks' => $tasks, 'quotas' => $quotas], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $charged = Subject::fromString($subject->value);
        $this->journal->eraseSubject($charged);
        $this->quota?->forgetEnded($charged);

        return ErasureReport::of(self::MODULE, [JournalEntry::TABLE => ErasureEffect::Deleted] + (true === $this->quota?->countsBySubject() ? [self::COUNTERS => ErasureEffect::AwaitsExpiry] : []));
    }
}
