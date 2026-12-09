<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\TermsBundle\Domain\Contract\ReminderLog;

/**
 * The reminders sent in `phil_terms_reminder`, through DBAL: the primary key on policy, version, member and day
 * refuses a second insert, so that of two runs at once only one claims a member.
 */
final readonly class DbalReminderLog implements ReminderLog
{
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
        $this->connection->executeStatement(
            'DELETE FROM '.TermsTables::REMINDERS.' WHERE policy = ? AND version = ? AND reminded_on = ? AND member IN (?)',
            [$policy, $version, $day, $members],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ArrayParameterType::STRING],
        );
    }

    #[Override]
    public function forgetBefore(string $day): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.TermsTables::REMINDERS.' WHERE reminded_on < ?', [$day]);
    }

    #[Override]
    public function erase(string $member): int
    {
        return (int) $this->connection->delete(TermsTables::REMINDERS, ['member' => $member]);
    }
}
