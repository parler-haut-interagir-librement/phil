<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\Exception\InstanceBlockRefused;
use Phil\UserBlocksBundle\Application\Exception\StoredBlockUnreadable;
use Phil\UserBlocksBundle\Application\InstanceBlock;

/**
 * The measures of the instance and their lifts in two tables of a Doctrine DBAL connection, keyed as the members'
 * measures are: the target as `kind:value`. A lift is kept once; lifting twice, or restoring what was not lifted,
 * changes nothing.
 */
final readonly class DbalInstanceBlocksStore implements InstanceBlocksStoreInterface
{
    /** @var non-empty-string */
    private string $blocks;

    /** @var non-empty-string */
    private string $lifts;

    public function __construct(
        private Connection $connection,
        string $prefix = UserBlocksTables::DEFAULT_PREFIX,
    ) {
        $this->blocks = UserBlocksTables::instanceBlocks($prefix);
        $this->lifts = UserBlocksTables::instanceLifts($prefix);
    }

    #[Override]
    public function save(InstanceBlock $block): void
    {
        $key = ['target' => $block->target->key()];
        $values = ['level' => $block->level->value, 'since' => UserBlocksTables::write($block->since)];

        if ($this->connection->update($this->blocks, $values, $key) > 0) {
            return;
        }

        try {
            // A savepoint inside the application's transaction, which PostgreSQL would abort on the refused INSERT.
            $this->connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->blocks, $key + $values));
        } catch (UniqueConstraintViolationException) {
            // A concurrent save inserted the row first, or the row already held these very values.
            $this->connection->update($this->blocks, $values, $key);
        }
    }

    #[Override]
    public function remove(Target $target): void
    {
        $this->connection->transactional(function (Connection $connection) use ($target): void {
            $connection->executeStatement('DELETE FROM '.$this->blocks.' WHERE target = ?', [$target->key()]);
            $connection->executeStatement('DELETE FROM '.$this->lifts.' WHERE target = ?', [$target->key()]);
        });
    }

    #[Override]
    public function all(): array
    {
        $blocks = [];

        foreach ($this->connection->fetchAllAssociative('SELECT target, level, since FROM '.$this->blocks.' ORDER BY id') as $row) {
            $blocks[] = $this->block($row);
        }

        return $blocks;
    }

    #[Override]
    public function lift(string $member, Target $target): void
    {
        try {
            $this->connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->lifts, ['member' => $member, 'target' => $target->key()]));
        } catch (UniqueConstraintViolationException) {
            // Already lifted: nothing more to keep.
        }
    }

    #[Override]
    public function restore(string $member, Target $target): void
    {
        $this->connection->executeStatement('DELETE FROM '.$this->lifts.' WHERE member = ? AND target = ?', [$member, $target->key()]);
    }

    #[Override]
    public function liftedBy(array $members): array
    {
        $lifted = [];

        // An empty list reads as IN (NULL), which matches no row.
        foreach ($this->connection->fetchAllAssociative('SELECT member, target FROM '.$this->lifts.' WHERE member IN (?) ORDER BY id', [$members], [ArrayParameterType::STRING]) as $row) {
            $lifted[$this->text($row, 'member', $this->lifts)][] = $this->text($row, 'target', $this->lifts);
        }

        return $lifted;
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->connection->executeStatement('DELETE FROM '.$this->lifts.' WHERE member = ?', [$member]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function block(array $row): InstanceBlock
    {
        [$kind, $value] = explode(':', $this->text($row, 'target', $this->blocks), 2) + [1 => ''];
        $kind = TargetKind::tryFrom($kind);
        $level = RestrictionLevel::tryFrom($this->text($row, 'level', $this->blocks));

        if (!$level instanceof RestrictionLevel) {
            throw StoredBlockUnreadable::column($this->blocks, 'level');
        }

        if (!$kind instanceof TargetKind) {
            throw StoredBlockUnreadable::column($this->blocks, 'target');
        }

        try {
            return new InstanceBlock(Target::of($kind, $value), $level, UserBlocksTables::read($row['since'], $this->blocks, 'since'));
        } catch (InstanceBlockRefused|UserBlocksExceptionInterface $refused) {
            throw StoredBlockUnreadable::column($this->blocks, 'target', $refused);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column, string $table): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw StoredBlockUnreadable::column($table, $column);
        }

        return $value;
    }
}
