<?php

declare(strict_types=1);

use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The page where a person picks a template, under the prefix the application gives it, behind its firewall:
 *
 *     phil_content_templates:
 *         resource: '@PhilContentTemplatesBundle/config/routes.php'
 *         prefix: /templates
 *
 * `/templates/content` offers the global templates of new content, `/templates/support-reply/queue/billing` the canned
 * replies of the billing queue and the global ones. Only GET: the page changes nothing.
 */
return static function (RoutingConfigurator $routes): void {
    $purpose = ['purpose' => 'content|support-reply|moderation-reply'];

    $routes->add(ChooseController::CHOOSE, '/{purpose}')->controller([ChooseController::class, 'choose'])->methods(['GET', 'HEAD'])->requirements($purpose);
    $routes->add(ChooseController::CHOOSE_IN, '/{purpose}/{type}/{id}')->controller([ChooseController::class, 'choose'])->methods(['GET', 'HEAD'])->requirements([...$purpose, 'type' => '[a-z0-9][a-z0-9._-]{0,63}', 'id' => '[^/]{1,255}']);
};
