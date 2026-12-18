<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\ModerationBundle\Domain\Contract\DeferralRepository;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\ValueObject\Deferral;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;

/**
 * The deferrals in `phil_moderation_deferral`, through DBAL, one row per target: a new deferral replaces the one before,
 * in a transaction. A row that no longer reads is left out.
 */
final readonly class DbalDeferralRepository implements DeferralRepository
{
    private const string COLUMNS = 'target_type, target_id, reason, resume_at, deferred_by, role, deferred_at';

    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    #[Override]
    public function defer(Deferral $deferral): void
    {
        $this->connection->transactional(function () use ($deferral): void {
            $this->lift($deferral->target);
            $this->connection->insert(ModerationTables::DEFERRALS, [
                'target_type' => $deferral->target->type,
                'target_id' => $deferral->target->id,
                'reason' => $deferral->reason,
                'resume_at' => $deferral->resumeAt,
                'deferred_by' => $deferral->deferredBy?->value,
                'role' => $deferral->role,
                'deferred_at' => $deferral->deferredAt,
            ], ['resume_at' => Types::DATETIME_UTC_IMMUTABLE, 'deferred_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }

    #[Override]
    public function on(TargetReference $target): ?Deferral
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM '.ModerationTables::DEFERRALS.' WHERE target_type = ? AND target_id = ?',
            [$target->type, $target->id],
        );

        return false === $row ? null : $this->hydrate($row);
    }

    #[Override]
    public function lift(TargetReference $target): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM '.ModerationTables::DEFERRALS.' WHERE target_type = ? AND target_id = ?',
            [$target->type, $target->id],
        );
    }

    #[Override]
    public function pending(DateTimeImmutable $now, int $limit, array $types = []): array
    {
        $where = 'resume_at > ?';
        $parameters = [$now];
        $parameterTypes = [Types::DATETIME_UTC_IMMUTABLE];

        if ([] !== $types) {
            $where .= ' AND target_type IN (?)';
            $parameters[] = $types;
            $parameterTypes[] = ArrayParameterType::STRING;
        }

        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery(
            'SELECT '.self::COLUMNS.' FROM '.ModerationTables::DEFERRALS.' WHERE '.$where.' ORDER BY resume_at, target_type, target_id',
            $limit,
        );

        return $this->hydrateAll($this->connection->fetchAllAssociative($sql, $parameters, $parameterTypes));
    }

    #[Override]
    public function madeBy(MemberId $moderator): array
    {
        return $this->hydrateAll($this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.ModerationTables::DEFERRALS.' WHERE deferred_by = ? ORDER BY deferred_at DESC, target_type, target_id',
            [$moderator->value],
        ));
    }

    #[Override]
    public function forget(MemberId $moderator): int
    {
        return (int) $this->connection->executeStatement('UPDATE '.ModerationTables::DEFERRALS.' SET deferred_by = NULL WHERE deferred_by = ?', [$moderator->value]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Deferral>
     */
    private function hydrateAll(array $rows): array
    {
        return array_values(array_filter(array_map($this->hydrate(...), $rows)));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ?Deferral
    {
        try {
            return new Deferral(
                TargetReference::of($this->rows->required($row, 'target_type'), $this->rows->required($row, 'target_id')),
                $this->rows->text($row, 'reason'),
                $this->rows->moment($row, 'resume_at'),
                MemberId::orNull($this->rows->text($row, 'deferred_by')),
                $this->rows->required($row, 'role'),
                $this->rows->moment($row, 'deferred_at'),
            );
        } catch (InvalidModeration) {
            return null;
        }
    }
}
