<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CertificatesBundle\Application\Listing;
use Phil\CertificatesBundle\Application\Renewals;
use Phil\CertificatesBundle\Domain\Exception\CertificateRefused;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Tests\Unit\Support\Chain;
use Phil\CertificatesBundle\Tests\Unit\Support\InMemoryCertificates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Listing::class)]
#[CoversClass(Renewals::class)]
#[CoversClass(Certificate::class)]
final class ListingTest extends TestCase
{
    private InMemoryCertificates $certificates;

    private Listing $listing;

    #[Override]
    protected function setUp(): void
    {
        $this->certificates = new InMemoryCertificates();
        $this->listing = new Listing($this->certificates);
    }

    public function testAWithdrawalFollowsTheRenewalsBothWays(): void
    {
        [$first, $second, $third] = Chain::of(3, $this->certificates);

        self::assertSame(3, $this->certificates->countListed($first->course));
        self::assertSame(['AAAAAAAAAAA2', 'AAAAAAAAAAA1', 'AAAAAAAAAAA3'], Chain::codes($this->listing->withdraw('aaaa-aaaa-aaa2')));
        self::assertSame(0, $this->certificates->countListed($first->course));
        self::assertSame([false, false, false], [$first->listed, $second->listed, $third->listed]);
        self::assertSame(6, $this->certificates->saved);

        self::assertSame([], $this->listing->withdraw('AAAAAAAAAAA2'));
        self::assertSame(6, $this->certificates->saved, 'Nothing changed, nothing is stored.');
    }

    public function testAWithdrawalReachesTheWholeChainFromEitherEndAndSkipsWhatIsNotListed(): void
    {
        [, $second] = Chain::of(4, $this->certificates);
        $second->unlist();

        self::assertSame(['AAAAAAAAAAA1', 'AAAAAAAAAAA3', 'AAAAAAAAAAA4'], Chain::codes($this->listing->withdraw('AAAAAAAAAAA1')));

        Chain::of(3, $this->certificates);
        $this->certificates->certificates = \array_slice($this->certificates->certificates, 0, 3, true);
        self::assertSame(['AAAAAAAAAAA3', 'AAAAAAAAAAA2', 'AAAAAAAAAAA1'], Chain::codes($this->listing->withdraw('AAAAAAAAAAA3')));
    }

    public function testACertificateIsPutBackAlone(): void
    {
        [$first, $second] = Chain::of(2, $this->certificates, false);

        self::assertSame($first, $this->listing->restore('aaaa-aaaa-aaa1'));
        self::assertTrue($first->listed);
        self::assertFalse($second->listed);
        self::assertSame(3, $this->certificates->saved);
    }

    public function testARevokedCertificateLeavesTheListAndIsNotPutBack(): void
    {
        [$certificate] = Chain::of(1, $this->certificates);
        $certificate->revoke('Fraud.', new DateTimeImmutable('2026-12-01 UTC'));

        self::assertSame(0, $this->certificates->countListed($certificate->course));
        self::assertSame(['AAAAAAAAAAA1'], Chain::codes($this->listing->withdraw('AAAAAAAAAAA1')));

        $this->expectException(CertificateRefused::class);
        $this->expectExceptionMessageIsOrContains('The certificate AAAA-AAAA-AAA1 is revoked: it is on no list.');

        $this->listing->restore('AAAAAAAAAAA1');
    }

    public function testAnUnknownCodeIsRefused(): void
    {
        $this->expectException(CertificateRefused::class);
        $this->expectExceptionMessageIsOrContains('There is no certificate 0000-0000-0000.');

        $this->listing->withdraw('0000-0000-0000');
    }
}
