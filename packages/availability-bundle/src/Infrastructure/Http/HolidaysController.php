<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Http;

use DateTimeZone;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * How each calendar of holidays is doing, and the button that reads a feed again, for a manager. No address is shown.
 */
final readonly class HolidaysController
{
    public function __construct(
        private Pages $pages,
        private HolidayFeeds $feeds,
        private string $timezone,
    ) {
    }

    public function holidays(Request $request): Response
    {
        $this->pages->enter(AvailabilityVoter::MANAGE);

        return $this->pages->render('holidays', [
            'calendars' => $this->feeds->overview(),
            'zone' => new DateTimeZone($this->timezone),
            'saved' => Pages::saved($request, ['refreshed', 'too_soon', 'unreadable']),
        ]);
    }

    public function refresh(Request $request, string $feed): Response
    {
        $this->pages->enter(AvailabilityVoter::MANAGE);
        $this->pages->check($request);

        if (!isset($this->feeds->labels()[$feed])) {
            throw new NotFoundHttpException();
        }

        return $this->pages->redirect('phil_availability_holidays', ['saved' => match ($this->feeds->refresh($feed)) {
            true => 'refreshed',
            false => 'too_soon',
            null => 'unreadable',
        }]);
    }
}
