<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Tests\Integration;

use Override;
use Phil\ApiKeysBundle\Infrastructure\Doctrine\DoctrineApiTokenRepository;
use Phil\ApiKeysBundle\Infrastructure\Privacy\ApiKeysPrivacy;
use Phil\ApiKeysBundle\Tests\Unit\Infrastructure\Privacy\ApiKeysPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(ApiKeysPrivacy::class)]
#[CoversClass(DoctrineApiTokenRepository::class)]
#[Group('postgresql')]
final class PostgreSqlApiKeysPrivacyTest extends ApiKeysPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
