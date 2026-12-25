<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Fixture;

use Phil\CarpoolBundle\Application\AreaLocator;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Infrastructure\Http\BoardController;
use Phil\CarpoolBundle\Infrastructure\Http\CarpoolPage;
use Phil\CarpoolBundle\Infrastructure\Http\RideController;
use Phil\CarpoolBundle\Infrastructure\Http\TeamController;
use RuntimeException;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\FilesystemLoader;

/**
 * The pages of the bundle without a kernel: its routes, its controllers and its templates over a `World`, in the
 * language given.
 */
final readonly class Pages
{
    public World $world;

    public Access $access;

    public Tokens $tokens;

    public RouteCollection $routes;

    private Environment $twig;

    private Translator $translator;

    private UrlGenerator $urls;

    /** @var array<string, BoardController|RideController|TeamController> */
    private array $controllers;

    public function __construct(?World $world = null, string $layout = '@PhilCarpool/layout.html.twig', ?CostSharing $costs = null)
    {
        $this->world = $world ?? new World();
        $this->access = new Access();
        $this->tokens = new Tokens();
        $root = \dirname(__DIR__, 3);
        $this->routes = new PhpFileLoader(new FileLocator($root.'/config'))->load('routes.php');
        $this->urls = new UrlGenerator($this->routes, new RequestContext());
        $this->translator = new Translator('en');
        $this->translator->addLoader('php', new CatalogLoader());

        foreach (['en', 'fr'] as $locale) {
            $this->translator->addResource('php', $root.'/translations/phil_carpool.'.$locale.'.php', $locale, 'phil_carpool');
        }

        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilCarpool');
        $loader->addPath(__DIR__.'/templates');

        $this->twig = new Environment($loader, ['strict_variables' => true]);
        $this->twig->addExtension(new TranslationExtension($this->translator));
        $this->twig->addExtension(new RoutingExtension($this->urls));
        $this->twig->addExtension(new IntlExtension());

        $page = new CarpoolPage($this->world->repository, $this->access, $this->access, $this->twig, $this->urls, $this->tokens, $layout);
        $areas = new AreaLocator();
        $costs ??= $this->world->costs;
        $rides = new Rides($this->world->repository, $costs, $this->world->clock, $this->world->dispatcher);
        $this->controllers = [
            BoardController::class => new BoardController($page, $this->world->board, $this->world->waiting, $areas, 7),
            RideController::class => new RideController($page, $this->world->board, $rides, $this->world->seats, $this->world->repository, $areas, $costs),
            TeamController::class => new TeamController($page, $this->world->board, $this->world->waiting, $this->world->rides),
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    public function get(string $path, array $query = [], string $member = 'ada', string $locale = 'en'): Response
    {
        return $this->handle(Request::create($path, 'GET', $query), $member, $locale);
    }

    /**
     * Posts a form with its CSRF token, unless the fields give another.
     *
     * @param array<string, mixed> $fields
     */
    public function post(string $path, array $fields, string $member = 'ada', string $locale = 'en'): Response
    {
        return $this->handle(Request::create($path, 'POST', $fields + ['_token' => 'token-phil_carpool']), $member, $locale);
    }

    public static function crawl(Response $response): Crawler
    {
        return new Crawler((string) $response->getContent(), 'http://localhost/');
    }

    private function handle(Request $request, string $member, string $locale): Response
    {
        $this->access->member = '' === $member ? null : $member;
        $request->setLocale($locale);
        $this->translator->setLocale($locale);
        $this->twig->addGlobal('app', ['request' => $request]);
        $parameters = new UrlMatcher($this->routes, new RequestContext()->fromRequest($request))->match($request->getPathInfo());
        [$class, $method] = \is_array($parameters['_controller']) ? $parameters['_controller'] : [null, null];
        unset($parameters['_controller'], $parameters['_route']);
        $action = [\is_string($class) ? $this->controllers[$class] ?? null : null, $method];
        $response = \is_callable($action) ? $action($request, ...$parameters) : null;

        return $response instanceof Response ? $response : throw new RuntimeException('A controller is a class and a method that answers.');
    }
}
