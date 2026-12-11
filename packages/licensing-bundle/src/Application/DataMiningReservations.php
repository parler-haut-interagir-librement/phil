<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Application;

use Phil\LicensingBundle\Domain\Contract\Licensable;
use Phil\LicensingBundle\Domain\Contract\LicenseDeclarationRepository;
use Phil\LicensingBundle\Domain\Model\LicenseDeclaration;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;
use Phil\LicensingBundle\Domain\ValueObject\SubjectReference;

/**
 * The reservation of the mining of a work: its declaration's own, else the site's, from the `data_mining`
 * configuration. Without a repository of declarations, every work follows the site.
 */
final readonly class DataMiningReservations
{
    public function __construct(
        private DataMiningReservation $site,
        private ?LicenseDeclarationRepository $declarations = null,
    ) {
    }

    public function site(): DataMiningReservation
    {
        return $this->site;
    }

    public function of(SubjectReference|Licensable|LicenseDeclaration $subject): DataMiningReservation
    {
        if (!$subject instanceof LicenseDeclaration) {
            $subject = $this->declarations?->declarationOf($subject instanceof Licensable ? $subject->licenseSubject() : $subject);
        }

        return $subject?->dataMining() ?? $this->site;
    }
}
