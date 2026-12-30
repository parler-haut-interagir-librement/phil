<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Integration;

use Override;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineCertificateRepository;
use Phil\CertificatesBundle\Infrastructure\Doctrine\DoctrineMemberRecords;
use Phil\CertificatesBundle\Infrastructure\Privacy\CertificatesPrivacy;
use Phil\CertificatesBundle\Tests\Unit\Infrastructure\Privacy\CertificatesPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(CertificatesPrivacy::class)]
#[CoversClass(DoctrineCertificateRepository::class)]
#[CoversClass(DoctrineMemberRecords::class)]
#[Group('postgresql')]
final class PostgreSqlCertificatesPrivacyTest extends CertificatesPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
