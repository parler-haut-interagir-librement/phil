<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Integration;

use Override;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The named rules on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DoctrineNamedRuleRepository::class)]
final class MySqlNamedRulesTest extends ServerNamedRulesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
