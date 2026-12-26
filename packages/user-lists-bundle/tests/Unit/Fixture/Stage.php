<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Fixture;

use Override;
use Phil\DataTableExport\Csv\CsvWriter;
use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\UserListsBundle\Application\ListChoices;
use Phil\UserListsBundle\Infrastructure\Http\AddToListsController;
use Phil\UserListsBundle\Infrastructure\Http\ExportController;
use Phil\UserListsBundle\Infrastructure\Http\ListController;
use Phil\UserListsBundle\Infrastructure\Http\ListFeedController;
use Phil\UserListsBundle\Infrastructure\Http\ListsController;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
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
use Twig\Loader\FilesystemLoader;

/**
 * The pages without a kernel: their routes under /lists, their templates in English, the lists in memory, and whoever is
 * signed in. An exception of a page reaches the test as it is.
 */
final class Stage implements CurrentMemberInterface
{
    public const string TOKEN = 'token-of-phil_user_lists';

    public readonly UserLists $lists;

    public readonly MeanwhileStore $store;

    public readonly Tokens $tokens;

    public readonly Translator $translator;

    private readonly RouteCollection $routes;

    /** @var array<class-string, object> */
    private readonly array $controllers;

    public function __construct(
        public ?string $member = 'ada',
        ?MemberDirectoryInterface $directory = null,
        ?Feed $feed = null,
        int $perPage = 50,
        bool $csv = true,
        ?MembershipPolicyInterface $policy = null,
    ) {
        $root = \dirname(__DIR__, 3);
        $this->store = new MeanwhileStore();
        $this->lists = new UserLists($this->store, new MockClock('2026-12-26 12:00:00 UTC'), null, $policy);
        $this->tokens = new Tokens();
        $this->routes = new PhpFileLoader(new FileLocator($root.'/config'))->load('routes.php');
        $this->routes->addPrefix('/lists');

        $this->translator = new Translator('en');
        $this->translator->addLoader('php', new TranslationLoader());

        foreach (['en', 'fr'] as $locale) {
            $this->translator->addResource('php', $root.'/translations/phil_user_lists.'.$locale.'.php', $locale, 'phil_user_lists');
        }

        $urls = new UrlGenerator($this->routes, new RequestContext());
        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilUserLists');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($this->translator));
        $twig->addExtension(new RoutingExtension($urls));

        $pages = new Pages($this->lists, $this, $this->tokens, $twig, $urls, '@PhilUserLists/layout.html.twig', $directory);
        $this->controllers = [
            ListsController::class => new ListsController($this->lists, $pages, $feed instanceof Feed),
            ListController::class => new ListController($this->lists, $pages, $feed instanceof Feed, $csv, $perPage),
            AddToListsController::class => new AddToListsController($this->lists, new ListChoices($this->lists), $pages),
            ListFeedController::class => new ListFeedController($this->lists, $pages, $perPage, $feed),
            ExportController::class => new ExportController($this->lists, $pages, $csv ? new CsvWriter() : null),
        ];
    }

    #[Override]
    public function current(): ?string
    {
        return $this->member;
    }

    /**
     * A list of a member, with these members on it.
     */
    public function list(string $owner = 'ada', string|ListDefinition $definition = 'Friends', string ...$members): UserList
    {
        $list = $this->lists->create($owner, \is_string($definition) ? new ListDefinition($definition) : $definition);

        foreach ($members as $member) {
            $this->lists->add($owner, $list->id, $member);
        }

        return $list;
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

    /**
     * What a streamed response writes.
     */
    public static function streamed(Response $response): string
    {
        ob_start();

        try {
            $response->sendContent();
        } finally {
            $content = ob_get_clean();
        }

        return (string) $content;
    }

    private function send(Request $request): Response
    {
        $route = new UrlMatcher($this->routes, new RequestContext('', $request->getMethod()))->matchRequest($request);
        $controller = $route['_controller'];
        [$class, $method] = \is_array($controller) ? $controller : [$controller, '__invoke'];
        \assert(\is_string($class) && \is_string($method));
        $call = [$this->controllers[$class] ?? throw new RuntimeException($class), $method];
        \assert(\is_callable($call));
        $arguments = \array_slice(array_diff_key($route, ['_controller' => 0, '_route' => 0]), 0);
        $takesRequest = '__invoke' === $method;
        $response = $takesRequest ? $call(...['request' => $request] + $arguments) : $call(...$arguments);
        \assert($response instanceof Response);

        return $response;
    }
}
