<?php

declare(strict_types=1);

use Phil\BookingBundle\Application\GuestLinks;
use Phil\BookingBundle\Infrastructure\Http\AppointmentController;
use Phil\BookingBundle\Infrastructure\Http\BookingController;
use Phil\BookingBundle\Infrastructure\Http\ProposalController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The pages of the visitors, imported by the application under a prefix of its choice once `phil_booking.page` is
 * enabled:
 *
 *     # config/routes/phil_booking.yaml
 *     phil_booking:
 *         resource: '@PhilBookingBundle/config/routes.php'
 *         prefix: /booking
 */
return static function (RoutingConfigurator $routes): void {
    $signed = ['reservation' => Requirement::UUID, 'signature' => '[0-9a-f]{64}'];

    $routes->add(GuestLinks::PAGE, '/{type}')
        ->controller(BookingController::class)
        ->requirements(['type' => '[A-Za-z0-9][A-Za-z0-9_-]{0,63}'])
        ->methods(['GET', 'POST']);
    $routes->add(GuestLinks::PROPOSAL, '/proposal/{proposal}/{signature}')
        ->controller(ProposalController::class)
        ->requirements(['proposal' => Requirement::UUID, 'signature' => '[0-9a-f]{64}'])
        ->methods(['GET', 'POST']);
    $routes->add(GuestLinks::APPOINTMENT, '/appointment/{reservation}/{signature}')
        ->controller([AppointmentController::class, 'show'])
        ->requirements($signed)
        ->methods(['GET']);
    $routes->add(GuestLinks::CALENDAR, '/appointment/{reservation}/{signature}/appointment.ics')
        ->controller([AppointmentController::class, 'calendar'])
        ->requirements($signed)
        ->methods(['GET']);
    $routes->add(GuestLinks::CANCEL, '/appointment/{reservation}/{signature}/cancel')
        ->controller([AppointmentController::class, 'cancel'])
        ->requirements($signed)
        ->methods(['POST']);
    $routes->add(GuestLinks::MOVE, '/appointment/{reservation}/{signature}/move')
        ->controller([AppointmentController::class, 'move'])
        ->requirements($signed)
        ->methods(['GET', 'POST']);
    $routes->add(GuestLinks::PAY, '/appointment/{reservation}/{signature}/pay')
        ->controller([AppointmentController::class, 'pay'])
        ->requirements($signed)
        ->methods(['POST']);
};
