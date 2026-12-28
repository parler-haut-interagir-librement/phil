<?php

declare(strict_types=1);

use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Domain\Repository\SegmentRepository;
use Phil\TranslationBundle\Infrastructure\Http\SameOriginGuard;
use Phil\TranslationMemory\Memory\TranslationMemory;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Application\DocumentReader;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\MessageFiles;
use Phil\TranslationUi\Application\PluralPreview;
use Phil\TranslationUi\Application\PublicationReport;
use Phil\TranslationUi\Application\ReviewQueue;
use Phil\TranslationUi\Application\SegmentEditor;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Infrastructure\Console\ExportMessagesCommand;
use Phil\TranslationUi\Infrastructure\Console\ImportMessagesCommand;
use Phil\TranslationUi\Infrastructure\Http\DocumentPreview;
use Phil\TranslationUi\Infrastructure\Http\OverviewController;
use Phil\TranslationUi\Infrastructure\Http\Pages;
use Phil\TranslationUi\Infrastructure\Http\QueueController;
use Phil\TranslationUi\Infrastructure\Http\SegmentController;
use Phil\TranslationUi\Infrastructure\Http\SessionPageMode;
use Phil\Ujo\Ujo;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/*
 * The services of the package, imported by an application with phil/translation-bundle, which may then replace any of
 * them:
 *
 *     # config/services.yaml
 *     imports:
 *         - { resource: '../vendor/phil/translation-ui/config/services.php' }
 *
 * The application gives its contents, one `DocumentProvider` per kind, and the `TranslationPolicy` of the bundle.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    // Symfony reads #[AutoconfigureTag] on the class of a service, not on the interfaces it implements.
    $builder->registerForAutoconfiguration(DocumentProvider::class)->addTag(DocumentProvider::TAG);

    $container->parameters()
        ->set('phil_translation_ui.languages', [])
        ->set('phil_translation_ui.domains', [])
        ->set('phil_translation_ui.source_locale', '%kernel.default_locale%')
        ->set('phil_translation_ui.directory', '%translator.default_path%')
        ->set('phil_translation_ui.layout', '@PhilTranslationUi/layout.html.twig');

    $services = $container->services();
    // The translator before any decoration: the marks of the pages never reach a catalogue.
    $catalogues = service('translator.default');

    $services->set(SiteLanguages::class)->args([param('phil_translation_ui.languages')]);
    $services->set(MessageDocuments::class)->tag(DocumentProvider::TAG)->args([
        $catalogues,
        service(UjoSegmenter::class),
        param('phil_translation_ui.source_locale'),
        param('phil_translation_ui.domains'),
    ]);
    $services->set(SiteDocuments::class)->public()->args([tagged_iterator(DocumentProvider::TAG), service(TranslationPolicy::class)]);
    $services->set(DocumentReader::class)->args([service(Translations::class), service(UjoSegmenter::class)]);
    $services->set(ReviewQueue::class)->args([service(SiteDocuments::class), service(DocumentReader::class)]);
    $services->set(PublicationReport::class)->public()->args([service(SiteDocuments::class), service(DocumentReader::class)]);
    $services->set(SegmentEditor::class)->public()->args([
        service(Translations::class),
        service(DocumentReader::class),
        service(TranslationPolicy::class),
        service('event_dispatcher')->nullOnInvalid(),
        service('logger')->nullOnInvalid(),
    ]);
    $services->set(PluralPreview::class);
    $services->set(MessageFiles::class)->public()->args([
        $catalogues,
        service(MessageDocuments::class),
        service(Translations::class),
        service(SegmentRepository::class),
        service(TranslationMemory::class),
        service(UjoSegmenter::class),
        service(ClockInterface::class),
    ]);

    $services->set(Pages::class)->args([
        service(SiteDocuments::class),
        service(SiteLanguages::class),
        service(TranslationPolicy::class),
        service(SameOriginGuard::class),
        service('twig'),
        service('router'),
        param('phil_translation_ui.layout'),
    ]);
    $services->set(DocumentPreview::class)->args([service(UjoSegmenter::class), service(Ujo::class)->nullOnInvalid()]);
    $services->set(OverviewController::class)->tag('controller.service_arguments')->args([
        service(Pages::class),
        service(DocumentReader::class),
        service(PublicationReport::class),
        service(SessionPageMode::class)->nullOnInvalid(),
    ]);
    $services->set(QueueController::class)->tag('controller.service_arguments')->args([service(Pages::class), service(ReviewQueue::class)]);
    $services->set(SegmentController::class)->tag('controller.service_arguments')->args([
        service(Pages::class),
        service(DocumentReader::class),
        service(SegmentEditor::class),
        service(Translations::class),
        service(MessageDocuments::class),
        service(PluralPreview::class),
        service(DocumentPreview::class),
        service('translator'),
    ]);

    $services->set(ImportMessagesCommand::class)->autoconfigure()->args([service(MessageFiles::class), service(SiteLanguages::class)]);
    $services->set(ExportMessagesCommand::class)->autoconfigure()->args([
        service(MessageFiles::class),
        service(SiteLanguages::class),
        service('translation.writer'),
        param('phil_translation_ui.directory'),
        param('phil_translation_ui.source_locale'),
    ]);
};
