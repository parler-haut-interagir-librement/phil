<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Http;

use Phil\CarpoolBundle\Application\AreaLocator;
use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pages of a participant: the rides to an event, their own carpool, and the list of those who wait for a ride.
 */
final readonly class BoardController
{
    public function __construct(
        private CarpoolPage $page,
        private CarpoolBoard $board,
        private WaitingList $waiting,
        private AreaLocator $areas,
        private int $maxSeats,
    ) {
    }

    public function board(Request $request, string $event): Response
    {
        $visit = $this->page->enter($event);
        $query = $request->query;
        $direction = Direction::tryFrom($query->getString('direction')) ?? Direction::ToEvent;
        $typed = $query->getString('near');
        $near = null;
        $refused = null;
        $seats = 1;
        $number = 1;

        try {
            $seats = max(1, min($this->maxSeats, CarpoolForm::number($query->getString('seats', '1'))));
            $number = CarpoolForm::number($query->getString('page', '1'));
            $near = '' === trim($typed) ? null : $this->areas->area($typed, $request->getLocale());
        } catch (InputRefused $inputRefused) {
            $refused = $inputRefused;
        }

        return $this->page->render('board', $visit, [
            'found' => $this->board->search($visit->event, $visit->member, $direction, $seats, $near, $number),
            'direction' => $direction,
            'directions' => Direction::cases(),
            'seats' => $seats,
            'near' => $typed,
            'max_seats' => $this->maxSeats,
        ], $refused);
    }

    public function mine(Request $request, string $event): Response
    {
        $visit = $this->page->enter($event);

        return $this->page->render('mine', $visit, [
            'mine' => $this->board->mine($visit->event, $visit->member),
            'saved' => CarpoolPage::saved($request, ['withdraw', 'cancel', 'join', 'leave']),
        ]);
    }

    /**
     * The form that puts a member on the waiting list, and takes them off it.
     */
    public function waiting(Request $request, string $event): Response
    {
        $visit = $this->page->enter($event);
        $refused = null;
        $fields = $request->request;

        if ($request->isMethod('POST')) {
            $action = $fields->getString('action');

            try {
                $this->page->check($request);
                $direction = CarpoolForm::direction($fields->getString('direction'));

                match ($action) {
                    'join' => $this->waiting->join($event, $direction, $visit->member, $this->areas->area($fields->getString('area'), $request->getLocale()), $this->seats($fields->getString('seats'))),
                    'leave' => $this->waiting->leave($event, $direction, $visit->member),
                    default => throw new BadRequestHttpException(),
                };

                return $this->page->redirect('phil_carpool_mine', $visit, ['saved' => $action]);
            } catch (InputRefused $refusal) {
                $refused = $refusal;
            } catch (NotFound) {
                throw new NotFoundHttpException();
            }
        }

        return $this->page->render('waiting', $visit, [
            'directions' => Direction::cases(),
            'max_seats' => $this->maxSeats,
            'values' => $refused instanceof InputRefused ? CarpoolForm::posted($fields) : ['direction' => $request->query->getString('direction'), 'area' => $request->query->getString('near'), 'seats' => '1'],
        ], $refused);
    }

    /**
     * @throws InputRefused when no car has as many
     */
    private function seats(string $typed): int
    {
        $seats = CarpoolForm::number($typed);

        return $seats <= $this->maxSeats ? $seats : throw InputRefused::because(Refusal::Seats, ['%max%' => $this->maxSeats]);
    }
}
