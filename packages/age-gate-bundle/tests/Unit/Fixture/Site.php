<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDeclarations;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Phil\AgeGateBundle\Infrastructure\Session\SessionAgeSignalStore;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateExtension;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateFormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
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
 * The bundle as an application serves it, without a kernel: the real templates, routes and catalogs, the visitor's
 * signal in a session, and a request whose locale, address and site's thresholds a test chooses.
 */
final readonly class Site
{
    public MockClock $clock;

    public Session $session;

    public RequestStack $requests;

    public SessionAgeSignalStore $store;

    public AgeCheck $check;

    public Environment $twig;

    public DeclarationGuard $guard;

    public AgeGateExtension $decisions;

    public AgeGateFormExtension $forms;

    public DeclarationController $controller;

    public function __construct(string $locale = 'en', string $uri = '/tables/7?seats=4', ?AgeBrackets $brackets = null)
    {
        $root = \dirname(__DIR__, 3);
        $brackets ??= AgeBrackets::quebec();
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-11T19:30:00Z'));
        $this->session = new Session(new MockArraySessionStorage());

        $request = Request::create($uri);
        $request->setLocale($locale);
        $request->setSession($this->session);

        $this->requests = new RequestStack([$request]);
        $this->store = new SessionAgeSignalStore($this->requests);
        $this->check = new AgeCheck($brackets, new AgeDeclarations($brackets, $this->store, $this->clock));

        $translator = new Translator($locale);
        $translator->addLoader('php', new CatalogLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_age_gate.'.$language.'.php', $language, 'phil_age_gate');
        }

        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilAgeGate');

        $this->twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $this->twig->addExtension(new TranslationExtension($translator));

        $routes = new RoutesLoader(new FileLocator($root.'/config'))->load('routes.php');
        $routes->addPrefix('/age');

        $this->guard = new DeclarationGuard(new CsrfTokenManager(null, new SessionTokenStorage($this->requests)));
        $this->decisions = new AgeGateExtension($this->check);
        $this->forms = new AgeGateFormExtension($this->check, $this->guard, new UrlGenerator($routes, new RequestContext()), $this->requests);
        $this->controller = new DeclarationController($this->check, $this->guard);
    }

    /**
     * A post of the age form, as a browser sends it, in the visitor's session.
     *
     * @param array<string, string> $fields
     */
    public function answer(array $fields): Request
    {
        $request = Request::create('/age/declaration', 'POST', $fields);
        $request->setSession($this->session);

        return $request;
    }
}
