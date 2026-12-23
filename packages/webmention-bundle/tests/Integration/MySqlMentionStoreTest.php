<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Integration;

use Override;
use Phil\WebmentionBundle\Infrastructure\Doctrine\DbalMentionStore;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionTables;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The queue on MySQL 8.4, at `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalMentionStore::class)]
#[CoversClass(MentionTables::class)]
#[Group('mysql')]
final class MySqlMentionStoreTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }

    public function testAnAdmissionWaitsForTheLockThenIsRefused(): void
    {
        self::assertEquals(1, $this->other->fetchOne("SELECT GET_LOCK(CONCAT('phil_webmention.', SUBSTRING(SHA2(DATABASE(), 256), 1, 40)), 0)"));
        self::assertFalse(new DbalMentionStore($this->connection)->admit(Web::mention(), 1));

        $this->other->fetchOne("SELECT RELEASE_LOCK(CONCAT('phil_webmention.', SUBSTRING(SHA2(DATABASE(), 256), 1, 40)))");
        self::assertTrue(new DbalMentionStore($this->connection)->admit(Web::mention(), 1));
        self::assertEquals(1, $this->other->fetchOne("SELECT IS_FREE_LOCK(CONCAT('phil_webmention.', SUBSTRING(SHA2(DATABASE(), 256), 1, 40)))"), 'the lock is given back');
    }
}
