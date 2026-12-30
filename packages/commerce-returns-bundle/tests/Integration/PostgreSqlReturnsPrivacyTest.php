<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Integration;

use Override;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineCustomerReturns;
use Phil\CommerceReturnsBundle\Infrastructure\Privacy\ReturnsPrivacy;
use Phil\CommerceReturnsBundle\Tests\Unit\Infrastructure\Privacy\ReturnsPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineCustomerReturns::class)]
#[CoversClass(ReturnsPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlReturnsPrivacyTest extends ReturnsPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
