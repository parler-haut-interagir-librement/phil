<?php

declare(strict_types=1);

namespace Phil\WaitlistBundle\Tests\Unit\Integration\Privacy;

use Override;
use Phil\WaitlistBundle\Infrastructure\Doctrine\DoctrineEntryRepository;
use Phil\WaitlistBundle\Integration\Privacy\WaitlistPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineEntryRepository::class)]
#[CoversClass(WaitlistPrivacy::class)]
final class WaitlistPrivacyTest extends WaitlistPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
