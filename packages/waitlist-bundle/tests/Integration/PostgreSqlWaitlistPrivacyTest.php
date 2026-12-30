<?php

declare(strict_types=1);

namespace Phil\WaitlistBundle\Tests\Integration;

use Override;
use Phil\WaitlistBundle\Infrastructure\Doctrine\DoctrineEntryRepository;
use Phil\WaitlistBundle\Integration\Privacy\WaitlistPrivacy;
use Phil\WaitlistBundle\Tests\Unit\Integration\Privacy\WaitlistPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineEntryRepository::class)]
#[CoversClass(WaitlistPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlWaitlistPrivacyTest extends WaitlistPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
