<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Integration;

use Override;
use Phil\PrivacyBundle\Application\AccountDeletion\AccountDeletions;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAccountDeletions;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AccountDeletions::class)]
#[CoversClass(DbalAccountDeletions::class)]
final class PostgreSqlAccountDeletionsTest extends ServerAccountDeletionsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
