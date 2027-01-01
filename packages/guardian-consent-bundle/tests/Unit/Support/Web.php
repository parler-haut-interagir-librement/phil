<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Phil\GuardianConsentBundle\Infrastructure\Http\FormGuard;
use Phil\GuardianConsentBundle\Infrastructure\Http\Pages;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Translation\Loader\PhpFileLoader as TranslationLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The pieces of the bundle's pages without a kernel: its routes under `/guardian-consent` on https://example.org,
 * its templates and its English messages.
 */
final class Web
{
    private static function root(): string
    {
        return \dirname(__DIR__, 3);
    }

    public static function urls(): UrlGenerator
    {
        $routes = new PhpFileLoader(new FileLocator(self::root().'/config'))->load('routes.php');
        $routes->addPrefix('/guardian-consent');

        return new UrlGenerator($routes, new RequestContext('', 'GET', 'example.org', 'https'));
    }

    public static function twig(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(self::root().'/templates', 'PhilGuardianConsent');

        $translator = new Translator('en');
        $translator->addLoader('php', new TranslationLoader());
        $translator->addResource('php', self::root().'/translations/phil_guardian_consent.en.php', 'en', 'phil_guardian_consent');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension(self::urls()));

        return $twig;
    }

    public static function pages(?string $noticeUrl = 'https://example.org/privacy', ?string $noticeVersion = '2026-01', ?Environment $twig = null): Pages
    {
        return new Pages($twig ?? self::twig(), Pages::DEFAULT_LAYOUT, $noticeUrl, $noticeVersion);
    }

    public static function guard(): FormGuard
    {
        return new FormGuard(new CsrfTokenManager(storage: new MemoryCsrfStorage()));
    }
}
