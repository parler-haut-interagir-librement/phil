<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Http;

use DateTimeImmutable;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Application\Invitations;
use Phil\BookingBundle\Application\PageTypes;
use Phil\BookingBundle\Application\SlotWeeks;
use Phil\BookingBundle\Domain\Exception\BookingException;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\Repository\TimeProposalRepository;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Infrastructure\RateLimiter\GuestRateLimiter;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page where one person chooses among the times proposed to them, opened by its signed address until it expires. An
 * answer refused — the time was just taken — leaves the proposal open.
 */
final readonly class ProposalController
{
    public function __construct(
        private TimeProposalRepository $proposals,
        private Invitations $invitations,
        private PageTypes $types,
        private GuestBookings $bookings,
        private GuestLinks $addresses,
        private SlotWeeks $weeks,
        private GuestForms $forms,
        private Refusals $refusals,
        private Pages $pages,
        private ClockInterface $clock,
        private ?GuestRateLimiter $limiter = null,
    ) {
    }

    public function __invoke(Request $request, string $proposal, string $signature): Response
    {
        $found = $this->addresses->opensProposal($proposal, $signature) ? $this->proposals->get($proposal) : null;

        if (!$found instanceof TimeProposal) {
            throw new NotFoundHttpException('This address opens no proposal.');
        }

        if (!$found->isOpen($this->clock->now())) {
            return $this->pages->render('closed', ['message' => $this->refusals->message('proposal')], Response::HTTP_GONE);
        }

        try {
            return $this->answer($request, $found, $this->types->get($found->type));
        } catch (AppointmentRefused|NotFound) {
            throw new NotFoundHttpException('The appointment type of the proposal takes no reservation.');
        } catch (GuestRefused $guestRefused) {
            return $this->pages->render('closed', ['message' => $this->refusals->message($guestRefused->reason)], Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * @throws GuestRefused when the form of the type's questions takes no answer
     * @throws NotFound     when the type's resource does not exist or takes no reservation
     */
    private function answer(Request $request, TimeProposal $proposal, PageType $page): Response
    {
        $form = $this->forms->create($page, withPackages: false);
        $form->handleRequest($request);

        $chosen = BookingController::start($request->request->getString('start'));
        $refused = [];
        $retryAfter = null;

        if ($form->isSubmitted() && !$chosen instanceof DateTimeImmutable) {
            $refused = [$this->refusals->message('choose')];
        } elseif ($form->isSubmitted() && $form->isValid() && $chosen instanceof DateTimeImmutable) {
            $retryAfter = $this->limiter?->retryAfter($request);
            $result = null === $retryAfter ? $this->accept($request, $proposal, $chosen, $form) : [$this->refusals->message('too_many')];

            if ($result instanceof Response) {
                return $result;
            }

            $refused = $result;
        }

        $response = $this->pages->render('proposal', [
            'page' => $page,
            'proposal' => $proposal,
            'starts' => $this->invitations->free($proposal),
            'chosen' => $chosen,
            'timezone' => $this->weeks->timezone($page->type),
            'form' => $form->createView(),
            'refused' => $refused,
        ], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        if (null !== $retryAfter) {
            $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', $retryAfter);
        }

        return $response;
    }

    /**
     * @param FormInterface<array<string, mixed>|null> $form
     *
     * @return Response|list<string> the appointment's page, or the reasons of the refusal, those of the answers being on
     *                               the form
     */
    private function accept(Request $request, TimeProposal $proposal, DateTimeImmutable $chosen, FormInterface $form): Response|array
    {
        $data = $form->getData() ?? [];

        try {
            $booked = $this->bookings->accept($proposal->id, $chosen, $this->forms->guest($data, $request->getLocale()), \is_array($data['answers'] ?? null) ? $data['answers'] : []);
        } catch (InvalidEntry $invalidEntry) {
            $this->forms->refuse($form, $invalidEntry);

            return [];
        } catch (BookingException|ReservationRefused $exception) {
            return $this->refusals->of($exception);
        }

        return $this->pages->redirect($this->addresses->appointment($booked->reservation));
    }
}
