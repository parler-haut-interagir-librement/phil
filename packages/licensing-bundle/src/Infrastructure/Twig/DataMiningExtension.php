<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Infrastructure\Twig;

use Phil\LicensingBundle\Application\DataMiningReservations;
use Phil\LicensingBundle\Domain\Contract\Licensable;
use Phil\LicensingBundle\Domain\Model\LicenseDeclaration;
use Phil\LicensingBundle\Domain\ValueObject\SubjectReference;
use Twig\Attribute\AsTwigFunction;

/**
 * `phil_licensing_tdm_meta(subject)`: the TDMRep `<meta>` elements of a work for the `<head>` of its page, those of the
 * site without a subject; nothing when they say nothing. In a page, they prevail over the headers and over
 * `/.well-known/tdmrep.json`.
 */
final readonly class DataMiningExtension
{
    public function __construct(
        private DataMiningReservations $reservations,
    ) {
    }

    #[AsTwigFunction(name: 'phil_licensing_tdm_meta', isSafe: ['html'])]
    public function tdmMeta(SubjectReference|Licensable|LicenseDeclaration|null $subject = null): string
    {
        $reservation = null === $subject ? $this->reservations->site() : $this->reservations->of($subject);
        $html = '';

        foreach ($reservation->tdmHeaders() as $name => $value) {
            $html .= \sprintf('<meta name="%s" content="%s">', $name, htmlspecialchars($value, \ENT_QUOTES));
        }

        return $html;
    }
}
