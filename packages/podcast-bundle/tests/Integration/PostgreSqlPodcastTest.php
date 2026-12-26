<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The podcasts on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversNamespace('Phil\PodcastBundle')]
#[Group('postgresql')]
final class PostgreSqlPodcastTest extends ServerTestCase
{
    /**
     * PostgreSQL gives up the whole transaction at the first refused row, unless a savepoint surrounds it.
     */
    public function testACountInATransactionOfTheApplicationHarmsNothingOfIt(): void
    {
        $world = $this->world();
        $id = $world->published()->id;

        self::assertSame(['false', 'false', 'false', 'true'], $this->race(array_fill(0, 4, ['count-inside', $id, 'listener'])));
        self::assertEquals([$id => 1, strrev($id) => 4], $world->log->totals([$id, strrev($id)]), 'what was written before in the transaction stays');
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
