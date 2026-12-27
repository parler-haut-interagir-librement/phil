<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\TermsBundle\Domain\Contract\ReminderLog;

/**
 * The reminders sent in `phil_terms_reminder`, through DBAL: the primary key on policy, version, member and day
 * refuses a second insert, so that of two runs at once only one claims a member.
 */
final readonly class DbalReminderLog implements ReminderLog
{
    /** MySQL's `utf8mb4_bin` ignores the spaces that end a text: without the lengths, `ann ` would equal `ann`. */
    private const string OF_MEMBER = 'member = ? AND LENGTH(member) = LENGTH(?)';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function claim(string $policy, int $version, array $members, string $day): array
    {
        $claimed = [];

        foreach ($members as $member) {
            try {
                $this->connection->insert(TermsTables::REMINDERS, ['policy' => $policy, 'version' => $version, 'member' => $member, 'reminded_on' => $day]);
                $claimed[] = $member;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        return $claimed;
    }

    #[Override]
    public function release(string $policy, int $version, array $members, string $day): void
    {
        foreach ($members as $member) {
            $this->connection->executeStatement(
                'DELETE FROM '.TermsTables::REMINDERS.' WHERE policy = ? AND version = ? AND reminded_on = ? AND '.self::OF_MEMBER,
                [$policy, $version, $day, $member, $member],
            );
        }
    }

    #[Override]
    public function forgetBefore(string $day): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.TermsTables::REMINDERS.' WHERE reminded_on < ?', [$day]);
    }

    #[Override]
    public function erase(string $member): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.TermsTables::REMINDERS.' WHERE '.self::OF_MEMBER, [$member, $member]);
    }
}
