<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Unit\Infrastructure\Privacy;

use Override;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineCertificateRepository;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineMemberRecords;
use Phil\CertificatesBundle\Infrastructure\Privacy\CertificatesPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CertificatesPrivacy::class)]
#[CoversClass(DoctrineCertificateRepository::class)]
#[CoversClass(DoctrineMemberRecords::class)]
final class CertificatesPrivacyTest extends CertificatesPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
