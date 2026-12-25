<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Application;

use Phil\CertificatesBundle\Domain\Contract\CertificateRepository;
use Phil\CertificatesBundle\Domain\Model\Certificate;

/**
 * The chain of the certificates that renew one another.
 */
final readonly class Renewals
{
    public function __construct(
        private CertificateRepository $certificates,
    ) {
    }

    /**
     * The certificates that renew this one, from the first to the last, whatever the status of each.
     *
     * @return list<Certificate>
     */
    public function after(Certificate $certificate): array
    {
        $renewals = [];

        while (($certificate = $this->certificates->findRenewalOf($certificate)) instanceof Certificate) {
            $renewals[] = $certificate;
        }

        return $renewals;
    }

    /**
     * The certificates this one renews, from the latest to the first.
     *
     * @return list<Certificate>
     */
    public function before(Certificate $certificate): array
    {
        $renewed = [];

        while (($certificate = $certificate->renews) instanceof Certificate) {
            $renewed[] = $certificate;
        }

        return $renewed;
    }
}
