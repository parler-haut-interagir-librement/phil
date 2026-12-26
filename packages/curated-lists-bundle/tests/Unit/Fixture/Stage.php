<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Fixture;

use Override;
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Infrastructure\Http\AddToListController;
use Phil\CuratedListsBundle\Infrastructure\Http\EntryController;
use Phil\CuratedListsBundle\Infrastructure\Http\ExportController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use RuntimeException;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\PhpFileLoader as TranslationLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The pages without a kernel: their routes under /lists, their templates in English, the lists in memory, and whoever is
 * signed in. An exception of a page reaches the test as it is.
 */
final class Stage implements CurrentMemberInterface
{
    public const string TOKEN = 'token-of-phil_curated_lists';

    public readonly CuratedLists $lists;

    public readonly MeanwhileStore $store;

    public readonly Tokens $tokens;

    public readonly Translator $translator;

    private readonly RouteCollection $routes;

    /** @var array<class-string, object> */
    private readonly array $controllers;

    public function __construct(
        public ?string $member = 'ada',
        ?MemberDirectoryInterface $directory = null,
        public readonly Items $items = new Items(),
        ?Finder $finder = null,
        int $perPage = 50,
        ?ContributionPolicyInterface $policy = null,
        bool $indexed = false,
        ?string $layout = null,
    ) {
        $root = \dirname(__DIR__, 3);
        $this->store = new MeanwhileStore();
        $this->lists = new CuratedLists($this->store, new MockClock('2026-12-26 12:00:00 UTC'), null, $policy);
        $this->tokens = new Tokens();
        $this->routes = new PhpFileLoader(new FileLocator($root.'/config'))->load('routes.php');
        $this->routes->addPrefix('/lists');

        $this->translator = new Translator('en');
        $this->translator->addLoader('php', new TranslationLoader());

        foreach (['en', 'fr'] as $locale) {
            $this->translator->addResource('php', $root.'/translations/phil_curated_lists.'.$locale.'.php', $locale, 'phil_curated_lists');
        }

        $urls = new UrlGenerator($this->routes, new RequestContext());
        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilCuratedLists');

        $layouts = new ArrayLoader(null === $layout ? [] : ['base.html.twig' => $layout]);

        $twig = new Environment(new ChainLoader([$loader, $layouts]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($this->translator));
        $twig->addExtension(new RoutingExtension($urls));

        $open = $policy instanceof ContributionPolicyInterface;
        $pages = new Pages($this->lists, $this, $items, $this->tokens, $twig, $urls, null === $layout ? '@PhilCuratedLists/layout.html.twig' : 'base.html.twig', $indexed, $directory);
        $this->controllers = [
            ListsController::class => new ListsController($this->lists, $pages, $open),
            ListController::class => new ListController($this->lists, $pages, $open, $perPage, $finder),
            EntryController::class => new EntryController($this->lists, $pages, $perPage),
            AddToListController::class => new AddToListController($this->lists, new ListAdditions($this->lists), $pages, $open),
            ListsOfItemController::class => new ListsOfItemController($this->lists, $pages, $perPage),
            ExportController::class => new ExportController($pages, new MarkdownExport($items), new OpmlExport($items)),
        ];
    }

    #[Override]
    public function current(): ?string
    {
        return $this->member;
    }

    /**
     * A list of a member, with these games on it.
     */
    public function list(string $owner = 'ada', string|ListDefinition $definition = 'Games', string ...$games): CuratedList
    {
        $list = $this->lists->create($owner, \is_string($definition) ? new ListDefinition($definition) : $definition);

        foreach ($games as $game) {
            $this->lists->add($owner, $list->id, new ItemRef('game', $game));
        }

        return $list;
    }

    /**
     * The games of a list, in their order.
     *
     * @return list<string>
     */
    public function games(CuratedList $list): array
    {
        return array_map(static fn (Entry $entry): string => $entry->item->id, $this->lists->entries($list->owner, $list->id));
    }

    public function entry(CuratedList $list, string $game): Entry
    {
        return $this->lists->entryOf($list->owner, $list->id, new ItemRef('game', $game)) ?? throw new RuntimeException($game);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function controller(string $class): object
    {
        $controller = $this->controllers[$class] ?? null;

        return $controller instanceof $class ? $controller : throw new RuntimeException($class);
    }

    public function get(string $uri): Response
    {
        return $this->send(Request::create($uri));
    }

    /**
     * Sends a form with its token, unless the fields hold another one.
     *
     * @param array<string, mixed>  $fields
     * @param array<string, string> $headers
     */
    public function post(string $uri, array $fields = [], array $headers = []): Response
    {
        $request = Request::create($uri, 'POST');
        $request->request->replace($fields + ['_token' => self::TOKEN]);
        $request->headers->add($headers);

        return $this->send($request);
    }

    /**
     * The text of a page, without its tags and with single spaces.
     */
    public static function text(Response $response): string
    {
        $text = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', (string) $response->getContent()), \ENT_QUOTES | \ENT_HTML5);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function send(Request $request): Response
    {
        $route = new UrlMatcher($this->routes, new RequestContext('', $request->getMethod()))->matchRequest($request);
        $class = $route['_controller'];
        \assert(\is_string($class));
        $call = [$this->controllers[$class] ?? throw new RuntimeException($class), '__invoke'];
        $arguments = array_diff_key($route, ['_controller' => 0, '_route' => 0]);
        $response = \call_user_func_array($call, ExportController::class === $class ? $arguments : ['request' => $request] + $arguments);
        \assert($response instanceof Response);

        return $response;
    }
}
