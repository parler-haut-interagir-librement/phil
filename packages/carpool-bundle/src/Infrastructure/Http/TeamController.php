<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Http;

use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page of the team of an event: who waits for a ride, a place to propose to each, and the rides to remove when one
 * should not be there.
 */
final readonly class TeamController
{
    public function __construct(
        private CarpoolPage $page,
        private CarpoolBoard $board,
        private WaitingList $waiting,
        private Rides $rides,
    ) {
    }

    public function team(Request $request, string $event): Response
    {
        $visit = $this->page->enterAsTeam($event);
        $refused = null;
        $number = 1;

        try {
            if ($request->isMethod('POST')) {
                $this->page->check($request);
                $action = $request->request->getString('action');
                $ride = $request->request->getString('ride');

                match ($action) {
                    'propose' => $this->waiting->propose($event, $request->request->getString('waiting'), $ride),
                    'remove' => $this->rides->removeFrom($event, $ride),
                    default => throw new BadRequestHttpException(),
                };

                return $this->page->redirect('phil_carpool_team', $visit, ['saved' => $action]);
            }

            $number = CarpoolForm::number($request->query->getString('page', '1'));
        } catch (InputRefused $refusal) {
            $refused = $refusal;
        } catch (NotFound) {
            throw new NotFoundHttpException();
        }

        return $this->page->render('team', $visit, [
            'view' => $this->board->team($visit->event, $visit->member, $number),
            'saved' => CarpoolPage::saved($request, ['propose', 'remove']),
        ], $refused);
    }
}
