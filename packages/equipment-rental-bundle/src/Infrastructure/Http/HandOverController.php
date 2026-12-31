<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalRefusal;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Form\HandOverType;
use Phil\EquipmentRentalBundle\Infrastructure\Form\PickData;
use Phil\Stockroom\Stockroom;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pieces leave: those chosen by the codes of their labels, or those the counter picks when none is. Pieces still in
 * their turnaround leave once someone ticks the box that says so.
 */
final readonly class HandOverController
{
    public const string ROUTE = 'phil_equipment_rental_hand_over';

    /** The pieces chosen one by one at most; a row takes a quantity. */
    private const int ROWS = 50;

    public function __construct(
        private Pages $pages,
        private FormFactoryInterface $forms,
        private Attempts $attempts,
        private Rentals $rentals,
        private RentalDirectory $directory,
        private RentalCounter $counter,
        private Stockroom $stockroom,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $this->pages->denyUnlessCounter();
        $rental = $this->rentals->get($id) ?? throw new NotFoundHttpException();

        if (RentalStatus::Confirmed !== $rental->status) {
            return $this->pages->done($request, 'done.nothing', RentalController::ROUTE, ['id' => $id]);
        }

        $pending = $this->counter->turnaroundPending($id);
        $picks = array_map(static fn (): PickData => new PickData(), range(1, min(self::ROWS, $this->pieces($rental))));
        $form = $this->forms->create(HandOverType::class, ['picks' => $picks, 'accepted' => false], ['action' => $this->pages->path(self::ROUTE, ['id' => $id])]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempts->run($form, 'hand_over', function () use ($form, $id, &$pending): void {
            $picked = $this->picked($form->get('picks')->getData());
            // A piece chosen by hand may be in its turnaround when others are ready: the page then warns of that one.
            $pending = $this->counter->turnaroundPending($id, $picked);
            $this->counter->handOver($id, $picked, true === $form->get('accepted')->getData());
        })) {
            return $this->pages->done($request, 'done.hand_over', RentalController::ROUTE, ['id' => $id]);
        }

        return $this->pages->render('hand_over', [
            'form' => $form->createView(),
            'rental' => $rental,
            'names' => $this->directory->names(array_map(static fn (RentedLine $line): string => $line->equipment, $rental->lines)),
            'preparation' => $this->counter->preparation($id),
            'turnarounds' => array_column(array_map(static fn (RentalRefusal $refusal): array => ['equipment' => $refusal->equipment, 'ready' => $refusal->readyAt], $pending), 'ready', 'equipment'),
        ], Pages::isRefused($form));
    }

    /**
     * The codes read become the items of the stockroom, whose exception says when one is not known.
     *
     * @return list<PickedPiece>
     */
    private function picked(mixed $picks): array
    {
        $pieces = [];

        foreach (is_iterable($picks) ? $picks : [] as $pick) {
            if ($pick instanceof PickData && null !== $pick->code) {
                $pieces[] = new PickedPiece($this->stockroom->itemByCode($pick->code)->id, $pick->quantity ?? 1, new Evidence($pick->note));
            }
        }

        return $pieces;
    }

    private function pieces(Rental $rental): int
    {
        return max(1, array_sum(array_map(static fn (RentedLine $line): int => $line->quantity, $rental->lines)));
    }
}
