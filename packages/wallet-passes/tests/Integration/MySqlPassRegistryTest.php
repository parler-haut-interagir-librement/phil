<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

#[CoversNothing]
#[Group('mysql')]
final class MySqlPassRegistryTest extends DbalPassRegistryTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    #[Override]
    protected function schema(): string
    {
        return 'mysql';
    }
}
