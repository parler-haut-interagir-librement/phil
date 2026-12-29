<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Integration;

use Override;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentTable;
use Phil\SmsBundle\Infrastructure\Doctrine\DbalConsentStore;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The store on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(Consents::class)]
#[CoversClass(DbalConsentStore::class)]
#[CoversClass(ConsentTable::class)]
final class MySqlConsentStoreTest extends ServerConsentStoreTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
