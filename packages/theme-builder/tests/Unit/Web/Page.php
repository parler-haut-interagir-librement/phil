<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Web;

use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader as RouteLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Twig as an application sets it up for the theme page, without a kernel.
 */
final class Page
{
    public const string ROOT = __DIR__.'/../../..';

    private function __construct()
    {
    }

    public static function twig(string $locale = 'en'): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(self::ROOT.'/templates', 'PhilThemeBuilder');

        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html', 'cache' => false]);
        $twig->addExtension(new TranslationExtension(self::translator($locale)));
        $twig->addExtension(new RoutingExtension(new UrlGenerator(new RouteLoader(new FileLocator(self::ROOT.'/config'))->load('routes.php'), new RequestContext())));
        $twig->addGlobal('app', ['request' => ['locale' => $locale]]);

        return $twig;
    }

    public static function translator(string $locale): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', self::ROOT.'/translations/phil_theme_builder.'.$language.'.php', $language, 'phil_theme_builder');
        }

        return $translator;
    }
}
