<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Infrastructure\Routing;

use Override;
use Phil\CertificatesBundle\Application\Contract\CertificateUrls;
use Phil\CertificatesBundle\Domain\ValueObject\VerificationCode;
use Phil\OpenBadges\Status\StatusListEntry;
use Phil\OpenBadgesBundle\Infrastructure\Routing\PublicOrigin;
use Phil\OpenBadgesBundle\Infrastructure\Routing\StatusListUrls;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The URLs of the register's routes and of the issuer's status lists, absolute. They are signed in credentials and
 * printed on certificates: with a `PublicOrigin`, they name the canonical address of the site rather than the host of
 * the request.
 */
final readonly class RoutedCertificateUrls implements CertificateUrls
{
    public const string COURSE_ROUTE = 'phil_certificates_course';

    public const string CERTIFICATE_ROUTE = 'phil_certificates_certificate';

    public function __construct(
        private UrlGeneratorInterface $urls,
        private StatusListUrls $statusLists,
        private ?PublicOrigin $origin = null,
    ) {
    }

    #[Override]
    public function course(string $slug): string
    {
        return $this->url(self::COURSE_ROUTE, ['slug' => $slug]);
    }

    #[Override]
    public function certificate(VerificationCode $code): string
    {
        return $this->url(self::CERTIFICATE_ROUTE, ['code' => $code->value]);
    }

    #[Override]
    public function statusEntry(string $list, int $index): StatusListEntry
    {
        return $this->statusLists->entry($list, $index);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(string $route, array $parameters): string
    {
        return $this->origin?->url($route, $parameters) ?? $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
