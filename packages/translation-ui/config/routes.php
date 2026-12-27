<?php

declare(strict_types=1);

use Phil\TranslationUi\Infrastructure\Http\OverviewController;
use Phil\TranslationUi\Infrastructure\Http\QueueController;
use Phil\TranslationUi\Infrastructure\Http\Routes;
use Phil\TranslationUi\Infrastructure\Http\SegmentController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages, imported by the application under a prefix its firewall protects:
 *
 *     # config/routes/phil_translation_ui.yaml
 *     phil_translation_ui:
 *         resource: '../../vendor/phil/translation-ui/config/routes.php'
 *         prefix: /admin/translations
 */
return static function (RoutingConfigurator $routes): void {
    $language = ['language' => Routes::LANGUAGE];
    $document = ['document' => Routes::DOCUMENT_REFERENCE];

    $routes->add(Routes::OVERVIEW, '/')->controller([OverviewController::class, 'overview'])->methods(['GET']);
    $routes->add(Routes::PAGE_MODE, '/page-mode')->controller([OverviewController::class, 'pageMode'])->methods(['POST']);
    $routes->add(Routes::QUEUE, '/review/{language}')->controller(QueueController::class)->requirements($language)->methods(['GET']);
    $routes->add(Routes::PUBLICATION, '/publication/{language}')->controller([OverviewController::class, 'publication'])->requirements($language)->methods(['GET']);
    $routes->add(Routes::DOCUMENT, '/documents/{document}')->controller([OverviewController::class, 'document'])->requirements($document)->methods(['GET']);
    $routes->add(Routes::SEGMENT, '/documents/{document}/{language}')->controller([SegmentController::class, 'edit'])->requirements([...$document, ...$language])->methods(['GET']);
    $routes->add(Routes::SEGMENT_SAVE, '/documents/{document}/{language}')->controller([SegmentController::class, 'save'])->requirements([...$document, ...$language])->methods(['POST']);
    $routes->add(Routes::PREVIEW, '/documents/{document}/{language}/preview')->controller([SegmentController::class, 'preview'])->requirements([...$document, ...$language])->methods(['GET']);
};
