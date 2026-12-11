<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Infrastructure\Http;

use Phil\LicensingBundle\Application\DataMiningReservations;
use Phil\LicensingBundle\Domain\Contract\Licensable;
use Phil\LicensingBundle\Domain\Model\LicenseDeclaration;
use Phil\LicensingBundle\Domain\ValueObject\SubjectReference;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Writes the TDMRep headers of a work, `tdm-reservation` and `tdm-policy`, on the response of the request that names it
 * in its `_licensing_subject` attribute: a `SubjectReference`, a `Licensable` object or a `LicenseDeclaration`.
 *
 * The headers prevail over `/.well-known/tdmrep.json` for that response, so a work can differ from its site. A response
 * that already carries `tdm-reservation` keeps its own; a work and a site that say nothing get no header.
 */
final readonly class TdmReservationHeaders
{
    public const string ATTRIBUTE = '_licensing_subject';

    public function __construct(
        private DataMiningReservations $reservations,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $subject = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        $headers = $event->getResponse()->headers;

        if (!$event->isMainRequest() || $headers->has('tdm-reservation') || !($subject instanceof SubjectReference || $subject instanceof Licensable || $subject instanceof LicenseDeclaration)) {
            return;
        }

        foreach ($this->reservations->of($subject)->tdmHeaders() as $name => $value) {
            $headers->set($name, $value);
        }
    }
}
