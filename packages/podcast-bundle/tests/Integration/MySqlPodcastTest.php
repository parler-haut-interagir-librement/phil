<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The podcasts on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversNamespace('Phil\PodcastBundle')]
#[Group('mysql')]
final class MySqlPodcastTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
