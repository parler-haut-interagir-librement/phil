<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Support;

use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\FilesystemLoader;

/**
 * The bundle's routes, templates and catalogs without a kernel: the health endpoints under `/_health`, the queues
 * under `/admin/queues`, on example.com, in English unless a locale is given.
 */
final class Pages
{
    private function __construct()
    {
    }

    public static function urlGenerator(): UrlGenerator
    {
        $loader = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config/routes'));
        $routes = $loader->load('health.php');
        $routes->addPrefix('/_health');

        $queues = $loader->load('queues.php');
        $queues->addPrefix('/admin/queues');

        $routes->addCollection($queues);

        return new UrlGenerator($routes, new RequestContext(host: 'example.com', scheme: 'https'));
    }

    public static function twig(string $locale = 'en'): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'PhilMonitoring');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new RoutingExtension(self::urlGenerator()));
        $twig->addExtension(self::translation($locale));
        $twig->getExtension(CoreExtension::class)->setTimezone('UTC');

        return $twig;
    }

    public static function translation(string $locale = 'en'): TranslationExtension
    {
        return new TranslationExtension(self::translator($locale));
    }

    public static function translator(string $locale = 'en'): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('php', new CatalogLoader());

        foreach (['en', 'fr'] as $catalog) {
            $translator->addResource('php', \dirname(__DIR__, 3).'/translations/phil_monitoring.'.$catalog.'.php', $catalog, 'phil_monitoring');
        }

        return $translator;
    }
}
