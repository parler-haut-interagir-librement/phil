<?php

declare(strict_types=1);

namespace Phil\WorkshopsBundle\Tests\Unit\Integration\Privacy;

use Override;
use Phil\WorkshopsBundle\Domain\Model\Registration;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\DoctrineRegistrationRepository;
use Phil\WorkshopsBundle\Integration\Privacy\WorkshopsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineRegistrationRepository::class)]
#[CoversClass(Registration::class)]
#[CoversClass(WorkshopsPrivacy::class)]
final class WorkshopsPrivacyTest extends WorkshopsPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
