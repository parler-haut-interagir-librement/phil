<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Http;

use Phil\TimezoneDisplay\Exception\InvalidTimeZone;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Answers the offer of the browser's zone: "accept" saves the zone the browser filled in, "decline" records that the
 * visitor is not to be asked again. Either way the visitor goes back to the page they answered from.
 *
 * A visitor without an account, or an account that chose a zone since the page was shown, is sent back with nothing
 * saved.
 */
final readonly class OfferController
{
    public const string ROUTE = 'phil_timezone_display_offer';

    public const string ANSWER = 'answer';

    public const string ZONE = 'time_zone';

    public const string TARGET = '_target';

    public const string TOKEN = '_token';

    public function __construct(
        private VisitorTimeZone $zones,
        private OfferGuard $guard,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $form = $request->request;

        if (!$this->guard->isTrusted($form->getString(self::TOKEN))) {
            throw new AccessDeniedHttpException('The form of the time zone offer came without its CSRF token.');
        }

        $answer = $form->getString(self::ANSWER);

        try {
            match ($answer) {
                'accept' => $this->zones->accept($form->getString(self::ZONE)),
                'decline' => $this->zones->decline(),
                default => throw new UnprocessableEntityHttpException('The answer to the time zone offer is "accept" or "decline".'),
            };
        } catch (InvalidTimeZone $invalidTimeZone) {
            throw new UnprocessableEntityHttpException($invalidTimeZone->getMessage(), $invalidTimeZone);
        }

        return new RedirectResponse(OfferGuard::target($form->getString(self::TARGET)), Response::HTTP_SEE_OTHER);
    }
}
