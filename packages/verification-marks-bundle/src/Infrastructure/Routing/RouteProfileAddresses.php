<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Routing;

use Override;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The profile of a subject at the application's route, given the subject's identifier as one parameter, as an
 * absolute address: what a site links back to. Behind a proxy, the request context must know the public host, as
 * Symfony's trusted proxies or `router.request_context.host` tell it.
 */
final readonly class RouteProfileAddresses implements ProfileAddressesInterface
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private string $route,
        private string $parameter = 'id',
    ) {
    }

    #[Override]
    public function of(SubjectRef $subject): ?string
    {
        try {
            return $this->urls->generate($this->route, [$this->parameter => $subject->id], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (ExceptionInterface) {
            // An identifier the route's requirements refuse has no profile page.
            return null;
        }
    }
}
