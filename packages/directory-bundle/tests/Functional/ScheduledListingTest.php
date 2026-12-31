<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Override;
use Phil\DirectoryBundle\Application\Directory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Directory::class)]
final class ScheduledListingTest extends ScheduledListingTestCase
{
    #[Override]
    protected static function databaseUrl(): string
    {
        return 'sqlite:///%kernel.cache_dir%/scheduled.sqlite';
    }
}
