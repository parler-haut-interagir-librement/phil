<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Fixture;

use DateTimeZone;
use Phil\TimezoneDisplay\DisplayTimeZone;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Phil\TimezoneDisplayBundle\Infrastructure\Memory\InMemoryAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\LocalTimeExtension;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\TimeZoneOfferExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader as RoutesLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The bundle as an application serves it, without a kernel: the real templates, routes and catalogs, the accounts'
 * zones in memory, a site in Toronto, `ada` signed in, and a request whose locale and address a test chooses.
 */
final readonly class Site
{
    public InMemoryAccountTimeZoneStore $store;

    public SignedIn $current;

    public VisitorTimeZone $zones;

    public RequestStack $requests;

    public Environment $twig;

    public OfferGuard $guard;

    public UrlGenerator $urls;

    public LocalTimeExtension $times;

    public TimeZoneOfferExtension $offers;

    public OfferController $controller;

    public function __construct(string $locale = 'en', string $uri = '/events/7?day=2')
    {
        $root = \dirname(__DIR__, 3);
        $this->store = new InMemoryAccountTimeZoneStore();
        $this->current = new SignedIn('ada');
        $this->zones = new VisitorTimeZone(new DisplayTimeZone(new DateTimeZone('America/Toronto')), $this->store, $this->current);

        $request = Request::create($uri);
        $request->setLocale($locale);
        $request->setSession(new Session(new MockArraySessionStorage()));

        $this->requests = new RequestStack([$request]);

        $translator = new Translator($locale);
        $translator->addLoader('php', new CatalogLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_timezone_display.'.$language.'.php', $language, 'phil_timezone_display');
        }

        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilTimezoneDisplay');

        $this->twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $this->twig->addExtension(new TranslationExtension($translator));

        $routes = new RoutesLoader(new FileLocator($root.'/config'))->load('routes.php');
        $routes->addPrefix('/time-zone');

        $this->urls = new UrlGenerator($routes, new RequestContext());

        $this->guard = new OfferGuard(new CsrfTokenManager(null, new SessionTokenStorage($this->requests)));
        $this->times = new LocalTimeExtension($this->zones, new LocalTimeFormatter(), $this->requests, 'en');
        $this->offers = new TimeZoneOfferExtension($this->zones, $this->guard, $this->urls, $this->requests);
        $this->controller = new OfferController($this->zones, $this->guard);
    }

    /**
     * A post of the offer's form, as a browser sends it.
     *
     * @param array<string, string> $fields
     */
    public function answer(array $fields): Request
    {
        $request = Request::create('/time-zone/offer', 'POST', $fields);
        $current = $this->requests->getCurrentRequest();
        \assert($current instanceof Request);
        $request->setSession($current->getSession());

        return $request;
    }
}
