<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Form\CountData;
use Phil\EquipmentRentalBundle\Infrastructure\Form\TakeBackType;
use Phil\Stockroom\Stockroom;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pieces come back: for each item still out, how many are in good condition, damaged or lost. All come back in good
 * condition unless someone says otherwise; those left at zero stay out.
 */
final readonly class TakeBackController
{
    public const string ROUTE = 'phil_equipment_rental_take_back';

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
        $out = $this->out($rental);

        if ([] === $out) {
            return $this->pages->done($request, 'done.nothing', RentalController::ROUTE, ['id' => $id]);
        }

        $seen = \count($rental->returned);
        $names = $this->directory->names(array_values(array_map(static fn (HandedPiece $piece): string => $piece->equipment, $out)));
        $pieces = array_map(fn (HandedPiece $piece): array => [
            'name' => $names[$piece->equipment] ?? $piece->equipment,
            'code' => $this->stockroom->item($piece->item)->code ?? $piece->item,
            'quantity' => $piece->quantity,
        ], $out);
        $form = $this->forms->create(
            TakeBackType::class,
            ['seen' => (string) $seen] + array_map(static fn (HandedPiece $piece): CountData => new CountData($piece->quantity), $out),
            ['pieces' => $pieces, 'action' => $this->pages->path(self::ROUTE, ['id' => $id])],
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && (string) $seen !== $form->get('seen')->getData()) {
            return $this->pages->done($request, 'done.nothing', self::ROUTE, ['id' => $id]);
        }

        if ($form->isSubmitted() && $form->isValid() && $this->attempts->run($form, 'take_back', function () use ($form, $id, $out, $seen): void {
            $container = $form->get('container')->getData();
            $this->counter->takeBack($id, $this->counted($form, $out), \is_string($container) ? $container : null, $seen);
        })) {
            return $this->pages->done($request, 'done.take_back', RentalController::ROUTE, ['id' => $id]);
        }

        return $this->pages->render('take_back', ['form' => $form->createView(), 'rental' => $rental, 'pieces' => array_keys($out)], Pages::isRefused($form));
    }

    /**
     * The pieces out, by the name of their fields: `p` and the place of the item in the handover, which never moves.
     *
     * @return array<string, HandedPiece>
     */
    private function out(Rental $rental): array
    {
        $out = [];

        foreach ($rental->outstanding() as $piece) {
            $place = array_find_key($rental->handed, static fn (HandedPiece $handed): bool => $piece->equipment === $handed->equipment && $piece->item === $handed->item);
            $out['p'.$place] = $piece;
        }

        return $out;
    }

    /**
     * @param array<string, HandedPiece>     $out
     * @param FormInterface<covariant mixed> $form
     *
     * @return list<CountedPiece>
     */
    private function counted(FormInterface $form, array $out): array
    {
        $counted = [];

        foreach ($out as $name => $piece) {
            $count = $form->get($name)->getData();

            if (!$count instanceof CountData) {
                continue;
            }

            foreach ([[PieceCondition::Good, $count->good], [PieceCondition::Damaged, $count->damaged], [PieceCondition::Lost, $count->lost]] as [$condition, $quantity]) {
                if (null !== $quantity && $quantity > 0) {
                    $counted[] = new CountedPiece($piece->item, $quantity, $condition, new Evidence($count->note));
                }
            }
        }

        return $counted;
    }
}
