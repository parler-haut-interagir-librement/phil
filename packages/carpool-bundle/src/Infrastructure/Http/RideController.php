<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Http;

use Phil\CarpoolBundle\Application\AreaLocator;
use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pages of a ride: the form that offers it, the one that changes it, and the ride itself, where a passenger asks
 * for seats and the driver answers. Each form says in `action` what it does.
 */
final readonly class RideController
{
    /** The choice of the form that offers the ride there and the one back. */
    private const string BOTH_WAYS = 'both';

    public function __construct(
        private CarpoolPage $page,
        private CarpoolBoard $board,
        private Rides $rides,
        private Seats $seats,
        private CarpoolRepository $repository,
        private AreaLocator $areas,
        private CostSharing $costs,
    ) {
    }

    public function offer(Request $request, string $event): Response
    {
        $visit = $this->page->enter($event);
        $refused = null;

        if ($request->isMethod('POST')) {
            try {
                $this->page->check($request);

                return $this->page->redirect('phil_carpool_ride', $visit, ['ride' => $this->offered($request, $visit)->id, 'saved' => 'offer']);
            } catch (InputRefused $refusal) {
                $refused = $refusal;
            }
        }

        return $this->form($visit, null, $refused instanceof InputRefused ? CarpoolForm::posted($request->request) : ['way' => $request->query->getString('direction')], $refused);
    }

    public function edit(Request $request, string $event, string $ride): Response
    {
        $visit = $this->page->enter($event);
        $found = $this->repository->ride($ride);

        if (!$found instanceof Ride || $found->event !== $visit->event->id || !$found->isDrivenBy($visit->member)) {
            throw new NotFoundHttpException();
        }

        $refused = null;

        if ($request->isMethod('POST')) {
            try {
                $this->page->check($request);
                $area = $this->areas->area($request->request->getString('area'), $request->getLocale());
                $this->rides->change($ride, $visit->member, CarpoolForm::offer($request->request, $area, $visit->event->timezone(), $this->costs->currency));

                return $this->page->redirect('phil_carpool_ride', $visit, ['ride' => $found->id, 'saved' => 'edit']);
            } catch (InputRefused $refusal) {
                $refused = $refusal;
            } catch (NotFound) {
                throw new NotFoundHttpException();
            }
        }

        return $this->form($visit, $found, $refused instanceof InputRefused ? CarpoolForm::posted($request->request) : CarpoolForm::of($found, $visit->event->timezone()), $refused);
    }

    public function ride(Request $request, string $event, string $ride): Response
    {
        $visit = $this->page->enter($event);
        $refused = null;

        try {
            if ($request->isMethod('POST')) {
                try {
                    $this->page->check($request);

                    return $this->act($request, $visit, $ride);
                } catch (InputRefused $refusal) {
                    $refused = $refusal;
                }
            }

            return $this->page->render('ride', $visit, [
                'view' => $this->board->ride($visit->event, $ride, $visit->member),
                'saved' => CarpoolPage::saved($request, ['offer', 'edit', 'ask', 'accept', 'decline', 'reconsider']),
                'posted_seats' => $request->request->has('seats') ? $request->request->getString('seats') : null,
            ], $refused);
        } catch (NotFound) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function act(Request $request, Visit $visit, string $ride): Response
    {
        $fields = $request->request;
        $action = $fields->getString('action');
        $about = $fields->getString('request');
        $found = $this->repository->ride($ride);

        // The access was checked for the event of the address: the services take any ride, and any request for it.
        if (!$found instanceof Ride || $found->event !== $visit->event->id
            || (\in_array($action, ['withdraw', 'accept', 'decline', 'reconsider'], true) && $this->repository->request($about)?->ride !== $found->id)) {
            throw NotFound::of('ride');
        }

        match ($action) {
            'ask' => $this->seats->ask($ride, $visit->member, CarpoolForm::number($fields->getString('seats')), $fields->getBoolean('both_ways')),
            'withdraw' => $this->seats->withdraw($about, $visit->member),
            'accept' => $this->seats->accept($about, $visit->member),
            'decline' => $this->seats->decline($about, $visit->member),
            'reconsider' => $this->seats->reconsider($about, $visit->member),
            'cancel' => $this->rides->cancel($ride, $visit->member),
            default => throw new BadRequestHttpException(),
        };

        // The ride cancelled is gone, and the one left may be hidden from who left it.
        return \in_array($action, ['withdraw', 'cancel'], true)
            ? $this->page->redirect('phil_carpool_mine', $visit, ['saved' => $action])
            : $this->page->redirect('phil_carpool_ride', $visit, ['ride' => $ride, 'saved' => $action]);
    }

    /**
     * @throws InputRefused
     */
    private function offered(Request $request, Visit $visit): Ride
    {
        $fields = $request->request;
        $way = $fields->getString('way');
        $direction = self::BOTH_WAYS === $way ? null : CarpoolForm::direction($way);
        $area = $this->areas->area($fields->getString('area'), $request->getLocale());
        $timezone = $visit->event->timezone();
        $offer = CarpoolForm::offer($fields, $area, $timezone, $this->costs->currency);

        try {
            return $direction instanceof Direction
                ? $this->rides->offer($visit->event->id, $visit->member, $direction, $offer)
                : $this->rides->offerBothWays($visit->event->id, $visit->member, $offer, CarpoolForm::offer($fields, $area, $timezone, $this->costs->currency, back: true))[0];
        } catch (NotFound) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * @param array<string, string|list<string>> $values
     */
    private function form(Visit $visit, ?Ride $ride, array $values, ?InputRefused $refused): Response
    {
        return $this->page->render('form', $visit, [
            'ride' => $ride?->id,
            'values' => $values,
            'features' => RideFeature::cases(),
            'max_seats' => $this->rides->maxSeats,
            'rate' => $this->costs->isOn() ? $this->costs->rate : null,
        ], $refused);
    }
}
