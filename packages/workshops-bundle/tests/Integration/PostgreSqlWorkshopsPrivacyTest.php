<?php

declare(strict_types=1);

namespace Phil\WorkshopsBundle\Tests\Integration;

use Override;
use Phil\WorkshopsBundle\Domain\Model\Registration;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\DoctrineRegistrationRepository;
use Phil\WorkshopsBundle\Integration\Privacy\WorkshopsPrivacy;
use Phil\WorkshopsBundle\Tests\Unit\Integration\Privacy\WorkshopsPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineRegistrationRepository::class)]
#[CoversClass(Registration::class)]
#[CoversClass(WorkshopsPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlWorkshopsPrivacyTest extends WorkshopsPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
