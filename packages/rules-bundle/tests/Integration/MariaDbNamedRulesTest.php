<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Integration;

use Override;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The named rules on MariaDB 11.8, read from `PHIL_TEST_MARIADB_URL`.
 */
#[CoversClass(DoctrineNamedRuleRepository::class)]
final class MariaDbNamedRulesTest extends ServerNamedRulesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MARIADB_URL';
    }
}
