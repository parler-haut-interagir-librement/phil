<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\NewsletterBundle\Domain\Contract\SendRunRepository;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\SendRun;

/**
 * The send runs in the table `phil_newsletter_send_run`. A count is added to by one `UPDATE` that adds to the column,
 * and a state changes by an `UPDATE` that names the state it changes from, so that the workers of one run lose
 * nothing to each other.
 */
final readonly class DbalSendRunRepository implements SendRunRepository
{
    private const string COLUMNS = 'id, campaign_id, run_number, status, pause_reason, queued, sent, failed, skipped, bounced, complained, base_sent, base_failed, base_bounced, base_complained, started_at, queued_at, paused_at, ended_at, sender_profile';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function create(SendRun $run, ?string $layout = null): bool
    {
        $row = [
            'id' => $run->id,
            'campaign_id' => $run->campaignId,
            'run_number' => $run->number,
            'status' => $run->status->value,
            'pause_reason' => $run->pauseReason?->value,
            'queued' => $run->queued,
            'started_at' => $run->startedAt->getTimestamp(),
            'queued_at' => $run->queuedAt?->getTimestamp(),
            'paused_at' => $run->pausedAt?->getTimestamp(),
            'ended_at' => $run->endedAt?->getTimestamp(),
            'sender_profile' => $run->senderProfile,
            'layout' => $layout,
        ];

        foreach (SendRunCounter::cases() as $counter) {
            $row[$counter->value] = $run->count($counter);
        }

        foreach (SendRun::BREAKER_COUNTERS as $counter) {
            $row['base_'.$counter->value] = $run->countAtResume($counter);
        }

        return Sql::insertUnlessPresent($this->connection, NewsletterSchema::SEND_RUNS, $row, ['id']);
    }

    #[Override]
    public function get(string $id): ?SendRun
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT %s FROM %s WHERE id = ?', self::COLUMNS, NewsletterSchema::SEND_RUNS), [$id]);

        return false === $row ? null : $this->run($row);
    }

    #[Override]
    public function layout(string $id): ?string
    {
        $layout = $this->connection->fetchOne(\sprintf('SELECT layout FROM %s WHERE id = ?', NewsletterSchema::SEND_RUNS), [$id]);

        return false === $layout ? null : Sql::nullableString($layout);
    }

    #[Override]
    public function stalled(DateTimeImmutable $startedSince, DateTimeImmutable $askedBefore): array
    {
        $columns = 'r.'.str_replace(', ', ', r.', self::COLUMNS);

        return array_map($this->run(...), $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM %s r INNER JOIN %s c ON c.id = r.campaign_id WHERE c.status = ? AND r.status = ? AND r.queued_at IS NULL AND r.started_at >= ? AND COALESCE(r.asked_at, r.started_at) <= ? ORDER BY r.started_at, r.id', $columns, NewsletterSchema::SEND_RUNS, NewsletterSchema::CAMPAIGNS),
            [CampaignStatus::Sending->value, SendRunStatus::Running->value, $startedSince->getTimestamp(), $askedBefore->getTimestamp()],
            // SQLite compares the result of COALESCE() with a text by its type, not as a number.
            [3 => ParameterType::INTEGER],
        ));
    }

    #[Override]
    public function askAgain(string $id, DateTimeImmutable $askedBefore, DateTimeImmutable $now): bool
    {
        return 1 === (int) $this->connection->executeStatement(
            \sprintf('UPDATE %s SET asked_at = ? WHERE id = ? AND COALESCE(asked_at, started_at) <= ?', NewsletterSchema::SEND_RUNS),
            [$now->getTimestamp(), $id, $askedBefore->getTimestamp()],
            [2 => ParameterType::INTEGER],
        );
    }

    #[Override]
    public function countPausedAutomatically(): int
    {
        return Sql::integer($this->connection->fetchOne(
            \sprintf('SELECT COUNT(*) FROM %s WHERE status = ? AND pause_reason <> ?', NewsletterSchema::SEND_RUNS),
            [SendRunStatus::Paused->value, PauseReason::Operator->value],
        ));
    }

    #[Override]
    public function ofCampaign(string $campaignId): array
    {
        return array_map($this->run(...), $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE campaign_id = ? ORDER BY run_number', self::COLUMNS, NewsletterSchema::SEND_RUNS), [$campaignId]));
    }

    #[Override]
    public function totalOfProfile(string $senderProfile, SendRunCounter $counter, DateTimeImmutable $since): int
    {
        return Sql::integer($this->connection->fetchOne(
            \sprintf('SELECT COALESCE(SUM(r.%s), 0) FROM %s r LEFT JOIN %s c ON c.id = r.campaign_id LEFT JOIN %s l ON l.id = c.list_id WHERE r.started_at >= ? AND COALESCE(r.sender_profile, c.sender_profile, l.sender_profile) = ?', $counter->value, NewsletterSchema::SEND_RUNS, NewsletterSchema::CAMPAIGNS, NewsletterSchema::LISTS),
            [$since->getTimestamp(), $senderProfile],
        ));
    }

    #[Override]
    public function add(string $runId, SendRunCounter $counter, int $by = 1): void
    {
        $this->connection->executeStatement(
            \sprintf('UPDATE %s SET %2$s = %2$s + ? WHERE id = ?', NewsletterSchema::SEND_RUNS, $counter->value),
            [$by, $runId],
            [ParameterType::INTEGER, ParameterType::STRING],
        );
    }

    #[Override]
    public function queuedAll(SendRun $run): void
    {
        $this->connection->update(NewsletterSchema::SEND_RUNS, ['queued' => $run->queued, 'queued_at' => $run->queuedAt?->getTimestamp()], ['id' => $run->id]);
    }

    #[Override]
    public function transition(SendRun $run, SendRunStatus $from): bool
    {
        return 1 === (int) $this->connection->update(NewsletterSchema::SEND_RUNS, [
            'status' => $run->status->value,
            'pause_reason' => $run->pauseReason?->value,
            'paused_at' => $run->pausedAt?->getTimestamp(),
            'ended_at' => $run->endedAt?->getTimestamp(),
            'base_sent' => $run->countAtResume(SendRunCounter::Sent),
            'base_failed' => $run->countAtResume(SendRunCounter::Failed),
            'base_bounced' => $run->countAtResume(SendRunCounter::Bounced),
            'base_complained' => $run->countAtResume(SendRunCounter::Complained),
        ], ['id' => $run->id, 'status' => $from->value]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function run(array $row): SendRun
    {
        $counts = [];
        $baseline = [];

        foreach (SendRunCounter::cases() as $counter) {
            $counts[$counter->value] = Sql::integer($row[$counter->value]);
        }

        foreach (SendRun::BREAKER_COUNTERS as $counter) {
            $baseline[$counter->value] = Sql::integer($row['base_'.$counter->value]);
        }

        $reason = Sql::nullableString($row['pause_reason']);

        return SendRun::restore(
            new SendRun(Sql::string($row['id']), Sql::string($row['campaign_id']), Sql::integer($row['run_number']), Sql::instant($row['started_at']), Sql::nullableString($row['sender_profile'])),
            SendRunStatus::from(Sql::string($row['status'])),
            null === $reason ? null : PauseReason::from($reason),
            Sql::integer($row['queued']),
            $counts,
            $baseline,
            Sql::nullableInstant($row['queued_at']),
            Sql::nullableInstant($row['paused_at']),
            Sql::nullableInstant($row['ended_at']),
        );
    }
}
