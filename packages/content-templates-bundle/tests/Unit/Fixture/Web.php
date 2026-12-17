<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit\Fixture;

use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Phil\ContentTemplatesBundle\Infrastructure\Http\Pages;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The bundle's page on real Twig, routing and translation, with the routes of `config/routes.php` under `/templates`
 * and the application's route `app_use` at `/new`, the store in memory and a clock at 23:30 UTC on 2026-12-16.
 */
final readonly class Web
{
    public const string PACKAGE = __DIR__.'/../../..';

    public InMemoryTemplateStore $store;

    public TemplateLibrary $library;

    public TemplateRenderer $renderer;

    public UrlGenerator $urls;

    public Pages $pages;

    public ScopeVoter $voter;

    public function __construct(string $locale = 'en')
    {
        $this->store = new InMemoryTemplateStore();
        $this->renderer = new TemplateRenderer(new MockClock('2026-12-16 23:30:00', 'UTC'));
        $this->library = new TemplateLibrary($this->store, $this->renderer);

        $routes = new RouteCollection();
        $pages = new PhpFileLoader(new FileLocator(self::PACKAGE.'/config'))->load('routes.php');
        $pages->addPrefix('/templates');

        $routes->addCollection($pages);
        $routes->add('app_use', new Route('/new'));

        $this->urls = new UrlGenerator($routes, new RequestContext());

        $translator = new Translator($locale);
        $translator->addLoader('php', new CatalogLoader());
        foreach (['en', 'fr'] as $catalog) {
            $translator->addResource('php', self::PACKAGE.'/translations/phil_content_templates.'.$catalog.'.php', $catalog, 'phil_content_templates');
        }

        $loader = new FilesystemLoader();
        $loader->addPath(self::PACKAGE.'/templates', 'PhilContentTemplates');

        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'name']);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension($this->urls));

        $this->pages = new Pages($twig);
        $this->voter = new ScopeVoter();
    }

    public function chooser(?string $useRoute = 'app_use', string $timezone = 'UTC'): ChooseController
    {
        return new ChooseController($this->library, $this->renderer, $this->voter, $this->pages, $this->urls, $useRoute, $timezone);
    }
}
