<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Infrastructure;

use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\FixedDestinations;
use Phil\MenuBuilderUi\Application\MenuEditor;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StartingOutline;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Infrastructure\Http\MenuBuilderController;
use Phil\MenuBuilderUi\Tests\Unit\MemoryOutlines;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The pages of the editor without a kernel: their templates and their texts, a menu `main` of two levels and a `footer`
 * of one, five destinations.
 */
final readonly class EditorPages
{
    public const string ROOT = __DIR__.'/../../..';

    public MemoryOutlines $outlines;

    public MenuBuilderController $controller;

    private RequestStack $requests;

    private CsrfTokenManager $tokens;

    private Translator $translator;

    /**
     * @param list<string>              $locales
     * @param list<DestinationProvider> $providers
     * @param list<string>|null         $menus     by default, `main` and `footer`
     */
    public function __construct(MenuAccess $access, array $locales = ['en', 'fr'], int $choices = 50, array $providers = [], ?array $menus = null, TokenStorageInterface $tokens = new MemoryTokens())
    {
        $this->outlines = new MemoryOutlines();
        $this->requests = new RequestStack();
        $this->translator = new Translator('en');
        $this->tokens = new CsrfTokenManager(new UriSafeTokenGenerator(), $tokens, '');
        $destinations = new Destinations([...$providers, new FixedDestinations([
            'home' => ['title' => 'Home page', 'route' => 'app_home'],
            'help' => ['title' => 'Help', 'route' => 'app_help', 'group' => 'Pages'],
            '1' => ['title' => 'One', 'route' => 'app_one', 'group' => 'Pages'],
            '01' => ['title' => 'Zero one', 'route' => 'app_zero_one', 'group' => 'Pages'],
            'social' => ['title' => 'Social', 'url' => 'https://social.example/@site'],
        ])]);
        $items = new OutlineItems($destinations, $locales);
        $default = Menu::of('default', [MenuItem::of('home', 'Start')->withRoute('app_home'), MenuItem::of('old', 'Old')->withUrl('/old')]);
        $declared = [
            'main' => new StoredMenu('main', 'Main <menu>', $this->outlines, $items, 2, $default),
            'footer' => new StoredMenu('footer', 'Footer', $this->outlines, $items, 1),
        ];
        $editor = new MenuEditor(array_map(static fn (string $name): StoredMenu => $declared[$name], $menus ?? ['main', 'footer']), $this->outlines, $destinations, new StartingOutline($destinations, $locales), new MockClock('2026-12-25 12:00:00 UTC'), null, $locales);
        $routes = new RouteCollection();
        $routes->add(MenuBuilderController::INDEX_ROUTE, new Route('/'));
        $routes->add(MenuBuilderController::EDIT_ROUTE, new Route('/{menu}'));
        $routes->add(MenuBuilderController::RESET_ROUTE, new Route('/{menu}/reset'));

        $urls = new UrlGenerator($routes, new RequestContext());

        $this->controller = new MenuBuilderController($editor, $destinations, $items, $access, $this->tokens, $this->twig($urls), $urls, $locales, $choices);
    }

    public function token(): string
    {
        return $this->tokens->getToken(MenuBuilderController::TOKEN_ID)->getValue();
    }

    public function index(): Response
    {
        $this->requests->push(Request::create('/'));

        return $this->controller->index();
    }

    /**
     * @param array<string, string> $query
     */
    public function open(string $menu = 'main', array $query = [], string $locale = 'en'): Response
    {
        return $this->handle($menu, Request::create('/'.$menu, 'GET', $query), $locale);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function post(string $action, array $fields = [], string $menu = 'main', string $locale = 'en'): Response
    {
        return $this->handle($menu, Request::create('/'.$menu, 'POST', ['_token' => $this->token(), 'revision' => '0', 'action' => $action, 'complete' => '1', ...$fields]), $locale);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function reset(array $fields = []): Response
    {
        $request = Request::create('/main/reset', 'POST', ['_token' => $this->token(), 'revision' => '0', ...$fields]);
        $this->requests->push($request);

        return $this->controller->reset($request, 'main');
    }

    /**
     * The fields of entries written as `a0:home b1`: their key, their depth and their destination.
     *
     * @return array<string, array{depth: string, label: array<string, string>, destination: string}>
     */
    public static function entries(string $written): array
    {
        $entries = [];

        foreach (explode(' ', $written) as $entry) {
            [$row, $destination] = [...explode(':', $entry), ''];
            $entries[$row[0]] = ['depth' => substr($row, 1), 'label' => ['en' => strtoupper($row[0]), 'fr' => strtoupper($row[0]).' fr'], 'destination' => $destination];
        }

        return $entries;
    }

    public static function crawl(Response $response): Crawler
    {
        return new Crawler((string) $response->getContent());
    }

    /**
     * The entries of a page, written as those posted.
     */
    public static function written(Response $response): string
    {
        return implode(' ', self::crawl($response)->filter('.phil-menu-entry')->each(static function (Crawler $entry): string {
            $destination = $entry->filter('select option[selected]');

            return $entry->attr('data-key').$entry->attr('data-depth').(0 === $destination->count() ? '' : ':'.$destination->attr('value'));
        }));
    }

    public static function status(Response $response): string
    {
        return self::crawl($response)->filter('[role="status"]')->text();
    }

    private function handle(string $menu, Request $request, string $locale): Response
    {
        $request->setLocale($locale);
        $this->translator->setLocale($locale);
        $this->requests->push($request);

        return $this->controller->edit($request, $menu);
    }

    private function twig(UrlGenerator $urls): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(self::ROOT.'/templates', 'PhilMenuBuilderUi');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $this->translator->addLoader('php', new PhpFileLoader());
        $this->translator->setFallbackLocales([]);

        foreach (['en', 'fr'] as $locale) {
            $this->translator->addResource('php', self::ROOT.'/translations/phil_menu_builder_ui.'.$locale.'.php', $locale, 'phil_menu_builder_ui');
        }

        $twig->addExtension(new TranslationExtension($this->translator));
        $twig->addExtension(new RoutingExtension($urls));

        $app = new AppVariable();
        $app->setRequestStack($this->requests);

        $twig->addGlobal('app', $app);

        return $twig;
    }
}
