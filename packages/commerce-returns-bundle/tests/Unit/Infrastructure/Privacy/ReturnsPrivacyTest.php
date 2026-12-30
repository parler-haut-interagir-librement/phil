<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Infrastructure\Privacy;

use Override;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineCustomerReturns;
use Phil\CommerceReturnsBundle\Infrastructure\Privacy\ReturnsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineCustomerReturns::class)]
#[CoversClass(ReturnsPrivacy::class)]
final class ReturnsPrivacyTest extends ReturnsPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
