<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Integration;

use Override;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The named rules on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineNamedRuleRepository::class)]
final class PostgreSqlNamedRulesTest extends ServerNamedRulesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
