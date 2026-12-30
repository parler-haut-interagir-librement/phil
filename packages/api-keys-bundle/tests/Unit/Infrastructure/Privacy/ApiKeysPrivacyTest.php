<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Tests\Unit\Infrastructure\Privacy;

use Override;
use Phil\ApiKeysBundle\Infrastructure\Doctrine\DoctrineApiTokenRepository;
use Phil\ApiKeysBundle\Infrastructure\Privacy\ApiKeysPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ApiKeysPrivacy::class)]
#[CoversClass(DoctrineApiTokenRepository::class)]
final class ApiKeysPrivacyTest extends ApiKeysPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
