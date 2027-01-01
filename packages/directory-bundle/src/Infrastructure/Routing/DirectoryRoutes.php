<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Routing;

use Override;
use Phil\DirectoryBundle\Application\Genre;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Infrastructure\Http\ClaimController;
use Phil\DirectoryBundle\Infrastructure\Http\DirectoryController;
use Phil\DirectoryBundle\Infrastructure\Http\NearbyController;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolver;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The routes of every genre, loaded by `type: phil_directory`: `/{path}` lists the genre, `/{path}/{slug}` shows a
 * listing, and `/{path}/{new}`, `/{path}/{id}/{edit}`, `/{path}/{id}/{editors}`, `/{path}/{id}/{history}` and
 * `/{path}/{id}/{publish}` write it, each word as the configuration names it; `/{path}/{id}/{refuse}` answers its draft
 * and `/{path}/{id}/{confirm}` says it is still true. A genre with claims adds `/{path}/{claims}`,
 * `/{path}/{claims}/{claim}` and `/{path}/{id}/{claim}`, and one listed by distance `/{path}/{nearby}`.
 */
final class DirectoryRoutes implements LoaderInterface
{
    public const string TYPE = 'phil_directory';

    private ?LoaderResolverInterface $resolver = null;

    /**
     * @param array{new: string, edit: string, editors: string, history: string, publish: string, refuse: string, confirm: string, claim: string, claims: string, nearby: string} $words
     */
    public function __construct(
        private readonly Genres $genres,
        private readonly array $words,
    ) {
    }

    public static function name(string $genre, string $action): string
    {
        return 'phil_directory_'.$genre.'_'.$action;
    }

    #[Override]
    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();

        foreach ($this->genres->all() as $genre) {
            $path = $genre->path;
            $this->add($routes, $genre, 'index', $path, ['GET']);
            $this->add($routes, $genre, 'new', $path.'/'.$this->words['new'], ['GET', 'POST']);

            if ($genre->claims) {
                $this->add($routes, $genre, 'claims', $path.'/'.$this->words['claims'], ['GET'], controller: ClaimController::class);
                $this->add($routes, $genre, 'decide', $path.'/'.$this->words['claims'].'/{claim}', ['GET', 'POST'], ['claim' => Requirement::UUID], ClaimController::class);
                $this->add($routes, $genre, 'claim', $path.'/{id}/'.$this->words['claim'], ['GET', 'POST'], ['id' => Requirement::UUID], ClaimController::class);
            }

            if ($genre->nearby) {
                $this->add($routes, $genre, 'nearby', $path.'/'.$this->words['nearby'], ['GET', 'POST'], controller: NearbyController::class);
            }

            $this->add($routes, $genre, 'show', $path.'/{slug}', ['GET'], ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*']);

            foreach (['edit' => ['GET', 'POST'], 'editors' => ['GET', 'POST'], 'history' => ['GET'], 'publish' => ['POST'], 'refuse' => ['POST'], 'confirm' => ['POST']] as $action => $methods) {
                $this->add($routes, $genre, $action, $path.'/{id}/'.$this->words[$action], $methods, ['id' => Requirement::UUID]);
            }
        }

        return $routes;
    }

    /**
     * @param list<string>          $methods
     * @param array<string, string> $requirements
     * @param class-string          $controller
     */
    private function add(RouteCollection $routes, Genre $genre, string $action, string $url, array $methods, array $requirements = [], string $controller = DirectoryController::class): void
    {
        $routes->add(self::name($genre->key, $action), new Route($url, ['_controller' => [$controller, $action], 'genre' => $genre->key], $requirements, [], '', [], $methods));
    }

    #[Override]
    public function supports(mixed $resource, ?string $type = null): bool
    {
        return self::TYPE === $type;
    }

    #[Override]
    public function getResolver(): LoaderResolverInterface
    {
        return $this->resolver ?? new LoaderResolver([$this]);
    }

    #[Override]
    public function setResolver(LoaderResolverInterface $resolver): void
    {
        $this->resolver = $resolver;
    }
}
