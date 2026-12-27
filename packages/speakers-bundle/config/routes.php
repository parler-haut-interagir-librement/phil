<?php

declare(strict_types=1);

use Phil\SpeakersBundle\Infrastructure\Http\FeedbackController;
use Phil\SpeakersBundle\Infrastructure\Http\LinkRequestController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerPageController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerSpaceController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The pages of the bundle, imported under a prefix of the application's choice:
 *
 *     phil_speakers:
 *         resource: '@PhilSpeakersBundle/config/routes.php'
 *         prefix: /speakers
 *
 * The configuration `links.page` is then https://example.org/speakers/space.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('phil_speakers_space', '/space')
        ->controller([SpeakerSpaceController::class, 'space'])
        ->methods(['GET', 'POST']);
    $routes->add('phil_speakers_space_slides', '/space/slides/{slides}')
        ->controller([SpeakerSpaceController::class, 'slides'])
        ->requirements(['slides' => Requirement::UUID])
        ->methods(['GET']);
    $routes->add('phil_speakers_link', '/link')
        ->controller([LinkRequestController::class, 'request'])
        ->methods(['GET', 'POST']);
    $routes->add('phil_speakers_slides', '/slides/{slides}')
        ->controller([SpeakerPageController::class, 'slides'])
        ->requirements(['slides' => Requirement::UUID])
        ->methods(['GET']);
    $routes->add('phil_speakers_feedback', '/talks/{talk}/feedback')
        ->controller([FeedbackController::class, 'feedback'])
        ->requirements(['talk' => Requirement::UUID])
        ->methods(['GET', 'POST']);
    $routes->add('phil_speakers_page', '/{speaker}')
        ->controller([SpeakerPageController::class, 'page'])
        ->requirements(['speaker' => Requirement::UUID])
        ->methods(['GET']);
};
