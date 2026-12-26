<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Http;

use DateTimeImmutable;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Application\PageTypes;
use Phil\BookingBundle\Application\SlotWeeks;
use Phil\BookingBundle\Domain\Exception\BookingException;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Repository\BookingLinkRepository;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Infrastructure\RateLimiter\GuestRateLimiter;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page where an appointment is booked: the free starts of a week, then a form for the start chosen, plain links and
 * forms that work without JavaScript. A start taken while the form was filled comes back with the reasons, and
 * what was typed.
 */
final readonly class BookingController
{
    /** The latest start read from an address: 1 January 2100. */
    private const int LATEST = 4_102_444_800;

    public function __construct(
        private PageTypes $types,
        private SlotWeeks $weeks,
        private GuestBookings $bookings,
        private GuestLinks $addresses,
        private BookingLinkRepository $links,
        private GuestForms $forms,
        private Refusals $refusals,
        private Pages $pages,
        private ClockInterface $clock,
        private ?GuestRateLimiter $limiter = null,
    ) {
    }

    public function __invoke(Request $request, string $type): Response
    {
        try {
            $page = $this->types->get($type);
        } catch (AppointmentRefused) {
            throw new NotFoundHttpException('No appointment type has this page.');
        }

        $link = $this->link($request, $page);

        if ($page->private && !$link instanceof BookingLink) {
            return $this->pages->render('closed', ['message' => $this->refusals->message('link')], Response::HTTP_NOT_FOUND);
        }

        $minutes = $request->query->getInt('minutes');
        $minutes = $page->type->offers($minutes) ? $minutes : $page->type->durations[0];

        $kept = $link instanceof BookingLink ? ['type' => $type, 'link' => $link->id, 'signature' => $request->query->getString('signature')] : ['type' => $type];
        $start = self::start($request->query->getString('start'));

        try {
            return $start instanceof DateTimeImmutable && $this->weeks->reaches($start)
                ? $this->form($request, $page, $link, $minutes, $start, $kept)
                : $this->week($request, $page, $minutes, $kept);
        } catch (GuestRefused $guestRefused) {
            return $this->pages->render('closed', ['message' => $this->refusals->message($guestRefused->reason)], Response::HTTP_NOT_FOUND);
        } catch (NotFound) {
            throw new NotFoundHttpException('The appointment type takes no reservation.');
        }
    }

    /**
     * A start written as a Unix timestamp.
     */
    public static function start(string $value): ?DateTimeImmutable
    {
        return 1 === preg_match('/\A[1-9]\d{0,9}\z/', $value) && (int) $value < self::LATEST ? new DateTimeImmutable('@'.$value) : null;
    }

    /**
     * @param array<string, string> $kept the parameters every address of the page keeps
     *
     * @throws NotFound when the type's resource does not exist or takes no reservation
     */
    private function week(Request $request, PageType $page, int $minutes, array $kept): Response
    {
        $week = $this->weeks->week($page->type, $request->query->getString('from'), $minutes);

        return $this->pages->render('week', ['page' => $page, 'week' => $week, 'kept' => $kept]);
    }

    /**
     * @param array<string, string> $kept
     *
     * @throws GuestRefused when the form of the type's questions takes no answer
     * @throws NotFound     when the type's resource does not exist or takes no reservation
     */
    private function form(Request $request, PageType $page, ?BookingLink $link, int $minutes, DateTimeImmutable $start, array $kept): Response
    {
        $form = $this->forms->create($page);
        $form->handleRequest($request);

        $refused = [];
        $retryAfter = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $retryAfter = $this->limiter?->retryAfter($request);

            if (null !== $retryAfter) {
                $refused = [$this->refusals->message('too_many')];
            } else {
                $data = $form->getData() ?? [];
                $package = \is_string($data['package'] ?? null) ? $data['package'] : null;

                try {
                    $booked = $this->bookings->book($page->type->id, $start, $this->forms->guest($data, $request->getLocale()), $minutes, $link?->id, \is_array($data['answers'] ?? null) ? $data['answers'] : [], $this->forms->holder(), $package);

                    return $this->pages->redirect($this->addresses->appointment($booked->reservation));
                } catch (InvalidEntry $invalidEntry) {
                    $this->forms->refuse($form, $invalidEntry);
                } catch (BookingException|ReservationRefused $exception) {
                    $refused = $this->refusals->of($exception);
                }
            }
        }

        $response = $this->pages->render('book', [
            'page' => $page,
            'form' => $form->createView(),
            'start' => $start,
            'minutes' => $minutes,
            'timezone' => $this->weeks->timezone($page->type),
            'refused' => $refused,
            'kept' => $kept,
        ], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        if (null !== $retryAfter) {
            $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', $retryAfter);
        }

        return $response;
    }

    /**
     * The private link of the address, signed, usable and of this type.
     */
    private function link(Request $request, PageType $page): ?BookingLink
    {
        $id = $request->query->getString('link');

        if ('' === $id || !$this->addresses->opensLink($id, $request->query->getString('signature'))) {
            return null;
        }

        $link = $this->links->get($id);

        return $link instanceof BookingLink && $link->type === $page->type->id && $link->isUsable($this->clock->now()) ? $link : null;
    }
}
