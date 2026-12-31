<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Application\Contract\Renters;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The rentals of the person signed in, to read only. Whose they are never comes from the address.
 */
final readonly class MyRentalsController
{
    public const string ROUTE = 'phil_equipment_rental_mine';

    public function __construct(
        private Pages $pages,
        private RentalDirectory $directory,
        private ClockInterface $clock,
        private int $perPage,
        private ?Renters $renters = null,
    ) {
    }

    /**
     * @throws AccessDeniedException when nobody is signed in
     * @throws NotFoundHttpException when the application does not say who its renters are
     */
    public function __invoke(Request $request): Response
    {
        $renters = $this->renters ?? throw new NotFoundHttpException();
        $holder = $renters->current() ?? throw new AccessDeniedException();
        $page = Pages::number($request);
        $rentals = $this->directory->ofHolder($holder, $this->perPage + 1, ($page - 1) * $this->perPage);
        $shown = \array_slice($rentals, 0, $this->perPage);

        return $this->pages->render('my_rentals', [
            'rentals' => $shown,
            'names' => $this->directory->names(array_merge(...array_map(static fn (Rental $rental): array => array_map(static fn (RentedLine $line): string => $line->equipment, $rental->lines), $shown))),
            'page' => $page,
            'more' => \count($rentals) > $this->perPage,
            'now' => $this->clock->now(),
        ]);
    }
}
