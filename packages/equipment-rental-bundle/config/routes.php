<?php

declare(strict_types=1);

use Phil\EquipmentRentalBundle\Infrastructure\Form\IdentifierFormat;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CalendarController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CounterController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\EquipmentController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\HandOverController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\KitController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\MyRentalsController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\NewRentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\RentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\TakeBackController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The pages of the rentals. The application mounts them under a prefix, one per locale if it likes:
 *
 *     # config/routes/phil_equipment_rental.yaml
 *     phil_equipment_rental:
 *         resource: '@PhilEquipmentRentalBundle/config/routes.php'
 *         prefix: /rental
 */
return static function (RoutingConfigurator $routes): void {
    $rental = ['id' => Requirement::UUID];
    $identifier = ['id' => IdentifierFormat::REQUIREMENT];

    $routes->add(CounterController::ROUTE, '/counter')->controller([CounterController::class, 'counter'])->methods(['GET']);
    $routes->add(CounterController::LIST_ROUTE, '/rentals')->controller([CounterController::class, 'rentals'])->methods(['GET']);
    $routes->add(NewRentalController::ROUTE, '/rentals/new')->controller(NewRentalController::class)->methods(['GET', 'POST']);
    $routes->add(RentalController::ROUTE, '/rentals/{id}')->controller([RentalController::class, 'show'])->requirements($rental)->methods(['GET']);
    $routes->add(RentalController::CONFIRM_ROUTE, '/rentals/{id}/confirm')->controller([RentalController::class, 'confirm'])->requirements($rental)->methods(['POST']);
    $routes->add(RentalController::CANCEL_ROUTE, '/rentals/{id}/cancel')->controller([RentalController::class, 'cancel'])->requirements($rental)->methods(['POST']);
    $routes->add(RentalController::MOVE_ROUTE, '/rentals/{id}/move')->controller([RentalController::class, 'move'])->requirements($rental)->methods(['POST']);
    $routes->add(RentalController::DEPOSIT_ROUTE, '/rentals/{id}/deposit')->controller([RentalController::class, 'deposit'])->requirements($rental)->methods(['POST']);
    $routes->add(RentalController::SETTLE_ROUTE, '/rentals/{id}/settle')->controller([RentalController::class, 'settle'])->requirements($rental)->methods(['POST']);
    $routes->add(HandOverController::ROUTE, '/rentals/{id}/hand-over')->controller(HandOverController::class)->requirements($rental)->methods(['GET', 'POST']);
    $routes->add(TakeBackController::ROUTE, '/rentals/{id}/take-back')->controller(TakeBackController::class)->requirements($rental)->methods(['GET', 'POST']);
    $routes->add(EquipmentController::LIST_ROUTE, '/equipment')->controller([EquipmentController::class, 'list'])->methods(['GET']);
    $routes->add(EquipmentController::NEW_ROUTE, '/new-equipment')->controller([EquipmentController::class, 'new'])->methods(['GET', 'POST']);
    $routes->add(EquipmentController::ROUTE, '/equipment/{id}')->controller([EquipmentController::class, 'edit'])->requirements($identifier)->methods(['GET', 'POST']);
    $routes->add(EquipmentController::ASIDE_ROUTE, '/equipment/{id}/set-aside')->controller([EquipmentController::class, 'setAside'])->requirements($identifier)->methods(['POST']);
    $routes->add(CalendarController::ROUTE, '/equipment/{id}/calendar')->controller(CalendarController::class)->requirements($identifier)->methods(['GET']);
    $routes->add(KitController::LIST_ROUTE, '/kits')->controller([KitController::class, 'list'])->methods(['GET']);
    $routes->add(KitController::NEW_ROUTE, '/new-kit')->controller([KitController::class, 'new'])->methods(['GET', 'POST']);
    $routes->add(KitController::ROUTE, '/kits/{id}')->controller([KitController::class, 'edit'])->requirements($identifier)->methods(['GET', 'POST']);
    $routes->add(MyRentalsController::ROUTE, '/my-rentals')->controller(MyRentalsController::class)->methods(['GET']);
};
