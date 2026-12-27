<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Integration;

use Override;
use Phil\LocaleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\LocaleBundle\Infrastructure\Doctrine\DoctrineAccountLocaleRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The table on MariaDB, whose default collation folds case and accents.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineAccountLocaleRepository::class)]
#[Group('mariadb')]
final class MariaDbAccountsTest extends ServerAccountsTestCase
{
    public function testTheIdentifierIsBinary(): void
    {
        self::assertSame('utf8mb4_bin', $this->entityManager->getConnection()->fetchOne("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'phil_locale_account' AND COLUMN_NAME = 'account'"));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MARIADB_URL';
    }
}
