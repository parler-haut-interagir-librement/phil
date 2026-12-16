<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Twig;

use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * `phil_time_zone_offer()`: the form that offers the browser's zone to the account signed in, when it has none and has
 * not declined; nothing otherwise. The form stays hidden until the `browser-time-zone` controller fills in the zone, so
 * that a browser that reports none, or runs no JavaScript, shows nothing.
 */
final readonly class TimeZoneOfferExtension
{
    public const string TEMPLATE = '@PhilTimezoneDisplay/offer.html.twig';

    public const string CONTROLLER = 'phil--timezone-display--browser-time-zone';

    public function __construct(
        private VisitorTimeZone $zones,
        private OfferGuard $guard,
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
    ) {
    }

    #[AsTwigFunction(name: 'phil_time_zone_offer', needsEnvironment: true, isSafe: ['html'])]
    public function offer(Environment $twig): string
    {
        if (!$this->zones->shouldOffer()) {
            return '';
        }

        return $twig->render(self::TEMPLATE, [
            'action' => $this->urls->generate(OfferController::ROUTE),
            'token' => $this->guard->token(),
            'target_path' => OfferGuard::target($this->requests->getCurrentRequest()?->getRequestUri() ?? '/'),
            'controller' => self::CONTROLLER,
            'fields' => ['answer' => OfferController::ANSWER, 'zone' => OfferController::ZONE, 'target' => OfferController::TARGET, 'token' => OfferController::TOKEN],
        ]);
    }
}
