<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Tests\Integration;

use Override;
use Phil\SchedulingPollBundle\Infrastructure\Doctrine\DoctrineRespondentRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The places of a poll on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineRespondentRepository::class)]
final class MySqlTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
