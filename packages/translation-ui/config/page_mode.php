<?php

declare(strict_types=1);

use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationUi\Application\Contract\PageMode;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\PageMarks;
use Phil\TranslationUi\Application\PageTranslations;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Infrastructure\Cache\PageModeCache;
use Phil\TranslationUi\Infrastructure\Http\MarkedPageListener;
use Phil\TranslationUi\Infrastructure\Http\SessionPageMode;
use Phil\TranslationUi\Infrastructure\Translation\MarkingTranslator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\KernelEvents;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;

/*
 * The translation from the public pages, apart because it decorates the translator of the whole application. Import it
 * after `services.php`.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(PageMarks::class)->tag('kernel.reset', ['method' => 'reset']);
    $services->set(SessionPageMode::class)->args([service('request_stack')]);
    $services->alias(PageMode::class, SessionPageMode::class);
    $services->set(PageTranslations::class)->public()->args([
        service(Translations::class),
        service(UjoSegmenter::class),
        service(PageMarks::class),
        service(PageMode::class),
        service(TranslationPolicy::class),
        service(SiteDocuments::class),
        service(SiteLanguages::class),
    ]);
    // The cache of the `cache` tag of Twig, when twig/cache-extra is installed.
    $services->set(PageModeCache::class)->decorate('twig.cache', null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)->args([
        service('.inner'),
        service(PageMode::class),
    ]);
    $services->set(MarkingTranslator::class)->decorate('translator')->args([
        service('.inner'),
        service(PageMode::class),
        service(PageMarks::class),
        service(MessageDocuments::class),
        service(SiteLanguages::class),
        service_closure(TranslationPolicy::class),
    ]);
    // After the listeners of the application, before the toolbar of the profiler, whose page holds no text to translate.
    $services->set(MarkedPageListener::class)->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'method' => 'onResponse', 'priority' => -100])->args([
        service(PageMode::class),
        service(PageMarks::class),
        service('router'),
        service('translator'),
    ]);
};
