<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Http;

use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The iCalendar stream of a secret address. A secret malformed, unknown, revoked, or whose account may no longer see
 * the calendar is answered as an address that does not exist.
 */
final readonly class FeedFileController
{
    public function __construct(
        private EditorialFeeds $feeds,
        private string $name = 'Editorial calendar',
    ) {
    }

    public function __invoke(Request $request, string $secret): Response
    {
        $stream = $this->feeds->read($secret, $this->name) ?? throw new NotFoundHttpException();
        $response = new Response($stream, Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename=editorial-calendar.ics',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        // The moment of the writing left out, the same calendar has the same tag.
        $response->setEtag(hash('xxh128', preg_replace('/^DTSTAMP:.*\R/m', '', $stream) ?? $stream));
        $response->isNotModified($request);

        return $response;
    }
}
