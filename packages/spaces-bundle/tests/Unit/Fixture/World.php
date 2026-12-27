<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Fixture;

use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceState;
use Phil\SpacesBundle\Application\SpaceAccess;
use Phil\SpacesBundle\Application\SpaceAdministration;
use Phil\SpacesBundle\Application\SpaceKinds;
use Phil\SpacesBundle\Infrastructure\Http\ModuleLabels;
use Phil\SpacesBundle\Infrastructure\Http\ModuleList;
use Phil\SpacesBundle\Infrastructure\Http\SettingsForm;
use Phil\SpacesBundle\Infrastructure\Http\SpaceGuard;
use Phil\SpacesBundle\Infrastructure\Http\SpaceModulesController;
use Phil\SpacesBundle\Infrastructure\RequestSpaceStore;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Phil\UxKitBundle\PhilUxKitBundle;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\Loader\ArrayLoader as MessagesLoader;
use Symfony\Component\Translation\Loader\PhpFileLoader as MessagesFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The bundle wired by hand, without a kernel, with its routes, its templates and its words.
 */
final readonly class World
{
    public const string TOKEN = 'the "token"';

    public WatchedStore $store;

    public RequestSpaceStore $memory;

    public Clubs $clubs;

    public Spaces $spaces;

    public SpaceAccess $access;

    public SpaceAdministration $administration;

    public Translator $translator;

    public Environment $twig;

    public SpaceRef $chess;

    private TokenStorage $tokens;

    private UrlMatcher $matcher;

    private SpaceModulesController $controller;

    /**
     * @param list<VoterInterface> $voters those of the application
     */
    public function __construct(array $voters = [], string $layout = '@PhilSpaces/layout.html.twig', string $locale = 'en', ?Clubs $clubs = null)
    {
        $this->chess = new SpaceRef('group', 'chess');
        $this->store = new WatchedStore();
        $this->memory = new RequestSpaceStore($this->store);
        $this->clubs = $clubs ?? new Clubs();
        $kinds = new SpaceKinds([$this->clubs]);
        $this->spaces = new Spaces(ModuleRegistry::fromArray(Modules::all()), $this->memory);
        $this->access = new SpaceAccess($this->spaces, $kinds);
        $this->administration = new SpaceAdministration($this->spaces);
        $this->tokens = new TokenStorage();

        $package = \dirname(__DIR__, 3);
        $routes = new PhpFileLoader(new FileLocator($package.'/config'))->load('routes.php');

        foreach (['club_forum', 'club_calendar', 'club_gallery', 'club_wiki'] as $name) {
            $routes->add($name, new Route('/clubs/{slug}/'.$name));
        }

        $context = new RequestContext();
        $this->matcher = new UrlMatcher($routes, $context);
        $urls = new UrlGenerator($routes, $context);

        $this->translator = new Translator($locale);
        $this->translator->addLoader('php', new MessagesFileLoader());
        $this->translator->addLoader('array', new MessagesLoader());
        $this->translator->addResource('php', $package.'/translations/phil_spaces.'.$locale.'.php', $locale, 'phil_spaces');
        $this->translator->addResource('array', [
            'club.member' => 'Member',
            'module.calendar' => 'Calendar',
            'spaces.forum.setting.motto' => 'Motto <u>',
            'spaces.forum.choice.sort.newest' => 'Newest <u>',
            'spaces.forum.permission.post' => 'Post <u>',
        ], $locale, 'modules');

        $files = new FilesystemLoader();
        $files->addPath($package.'/templates', 'PhilSpaces');
        $files->addPath(\dirname((string) new ReflectionClass(PhilUxKitBundle::class)->getFileName(), 2).'/templates', 'PhilUxKit');

        $this->twig = new Environment(new ChainLoader([$files, new ArrayLoader(['app.html.twig' => 'APP {% block title %}{% endblock %} {% block content %}{% endblock %}'])]), ['strict_variables' => true]);
        $this->twig->addExtension(new TranslationExtension($this->translator));
        $this->twig->addExtension(new RoutingExtension($urls));

        $csrf = new class implements CsrfTokenManagerInterface {
            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, World::TOKEN);
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return $this->getToken($tokenId);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return 'phil_spaces_manage' === $token->getId() && World::TOKEN === $token->getValue();
            }
        };
        $labels = new ModuleLabels($this->translator, 'modules');
        $this->controller = new SpaceModulesController(
            new SpaceGuard(new AuthorizationChecker($this->tokens, new AccessDecisionManager([new SpaceVoter($this->access), ...$voters])), $csrf, $this->twig, $urls, $kinds, $labels, $layout),
            $this->spaces,
            $this->administration,
            new ModuleList($this->spaces, $labels),
            $labels,
            new SettingsForm($labels),
        );
    }

    public static function user(string $name): InMemoryUser
    {
        return new InMemoryUser($name, null);
    }

    /**
     * What the page answers to the person, or its exception.
     *
     * @param array<array-key, mixed> $form
     */
    public function request(string $method, string $path, array $form = [], string $as = 'ada'): Response
    {
        $this->tokens->setToken('' === $as ? null : new UsernamePasswordToken(self::user($as), 'main'));
        $request = Request::create($path, $method, $form);
        $this->matcher->getContext()->fromRequest($request);
        $route = $this->matcher->match($request->getPathInfo());
        $arguments = array_values(array_filter($route, static fn (string $name): bool => !str_starts_with($name, '_'), \ARRAY_FILTER_USE_KEY));
        $action = $route['_controller'];
        \assert(\is_array($action) && SpaceModulesController::class === $action[0] && \is_string($action[1]));
        $response = new ReflectionMethod($this->controller, $action[1])->invoke($this->controller, $request, ...$arguments);
        \assert($response instanceof Response);

        return $response;
    }

    /**
     * @param array<array-key, mixed> $form
     */
    public function post(string $path, array $form = [], string $as = 'ada', ?int $version = null): Response
    {
        return $this->request('POST', '/group/chess'.$path, $form + ['_token' => self::TOKEN, 'version' => (string) ($version ?? $this->state()->version)], $as);
    }

    public function state(): SpaceState
    {
        return $this->spaces->state($this->chess);
    }
}
