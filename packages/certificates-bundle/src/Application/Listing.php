<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Application;

use DateTimeImmutable;
use Phil\CertificatesBundle\Domain\Contract\CertificateRepository;
use Phil\CertificatesBundle\Domain\Exception\CertificateRefused;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\ValueObject\VerificationCode;

/**
 * Whether a certificate is on its course's page, changed after the award when its holder changes their mind.
 *
 * A withdrawal also takes off the list the certificates this one renews and those that renew it: they show the same
 * name on the same page. A certificate is put back alone. The next renewal follows the choice of the certificate it
 * renews.
 */
final readonly class Listing
{
    public function __construct(
        private CertificateRepository $certificates,
    ) {
    }

    /**
     * @return list<Certificate> the certificates taken off the list by this call; none when none was on it
     */
    public function withdraw(string $code): array
    {
        $certificate = $this->get($code);
        $renewals = new Renewals($this->certificates);
        $withdrawn = [];

        foreach ([$certificate, ...$renewals->before($certificate), ...$renewals->after($certificate)] as $link) {
            if (!$link->listed) {
                continue;
            }

            $link->unlist();
            $this->certificates->save($link);
            $withdrawn[] = $link;
        }

        return $withdrawn;
    }

    public function restore(string $code): Certificate
    {
        $certificate = $this->get($code);

        if ($certificate->revokedAt instanceof DateTimeImmutable) {
            throw CertificateRefused::because(\sprintf('The certificate %s is revoked: it is on no list.', $certificate->code->formatted()));
        }

        $certificate->list();

        $this->certificates->save($certificate);

        return $certificate;
    }

    private function get(string $code): Certificate
    {
        return $this->certificates->findByCode(VerificationCode::fromString($code)->value) ?? throw CertificateRefused::because(\sprintf('There is no certificate %s.', $code));
    }
}
