<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use LogicException;
use Phil\EditorialCalendarBundle\Infrastructure\Http\BatchController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\PageKit;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/**
 * The controllers without an application: what each page is given stands for what it draws, and every form posts its
 * token unless told otherwise.
 */
final readonly class Browser
{
    public RecordingTwig $twig;

    public PageKit $kit;

    private CsrfTokenManager $csrf;

    public function __construct(
        private World $world,
        private ?Names $names = null,
        private int $perPage = 50,
    ) {
        $this->twig = new RecordingTwig();
        $storage = new class implements TokenStorageInterface {
            /** @var array<string, string> */
            private array $tokens = [];

            public function getToken(string $tokenId): string
            {
                return $this->tokens[$tokenId] ?? throw new LogicException('No token.');
            }

            public function setToken(string $tokenId, string $token): void
            {
                $this->tokens[$tokenId] = $token;
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function hasToken(string $tokenId): bool
            {
                return isset($this->tokens[$tokenId]);
            }
        };
        $this->csrf = new CsrfTokenManager(new UriSafeTokenGenerator(), $storage, '');
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $this->kit = new PageKit($world->access, new UrlGenerator($routes, new RequestContext()), $this->twig, $this->csrf, 'the layout');
    }

    /**
     * @param array<string, mixed> $query
     */
    public function calendar(array $query = []): Response
    {
        return $this->controller()->calendar(new Request($query));
    }

    /**
     * @param array<string, mixed> $form
     */
    public function move(array $form): Response
    {
        return $this->controller()->move($this->post($form));
    }

    public function unplaced(int $page = 1): Response
    {
        return $this->controller()->unplaced(new Request(['page' => $page]));
    }

    /**
     * @param array<string, mixed>|null $form
     * @param array<string, mixed>      $query
     */
    public function create(?array $form = null, array $query = [], string $locale = 'en'): Response
    {
        $request = null === $form ? new Request($query) : $this->post($form);
        $request->setLocale($locale);

        return $this->items()->create($request);
    }

    /**
     * @param array<string, mixed>|null $form
     */
    public function item(string $id, ?array $form = null, ?string $done = null): Response
    {
        return $this->items()->item(null === $form ? new Request(['done' => $done]) : $this->post($form), $id);
    }

    public function batches(int $page = 1, ?string $done = null): Response
    {
        return $this->batchPages()->batches(new Request(['page' => $page, 'done' => $done]));
    }

    /**
     * @param array<string, mixed>|null $form
     */
    public function batch(string $id, ?array $form = null, ?string $done = null): Response
    {
        return $this->batchPages()->batch(null === $form ? new Request(['done' => $done]) : $this->post($form), $id);
    }

    /**
     * @param array<string, mixed>|null $form
     */
    public function feed(?array $form = null, ?string $done = null): Response
    {
        $request = null === $form ? new Request() : $this->post($form);
        $request->query->set('done', $done ?? '');

        return new FeedController($this->kit, $this->world->feeds, $this->world->access, $this->world->time)($request);
    }

    /**
     * What the last page was given under a name.
     */
    public function given(string $name): mixed
    {
        return $this->twig->context[$name] ?? null;
    }

    /**
     * @param array<string, mixed> $form
     */
    private function post(array $form): Request
    {
        $request = new Request([], $form + ['_token' => $this->csrf->getToken(PageKit::CSRF)->getValue()]);
        $request->setMethod('POST');

        return $request;
    }

    private function controller(): CalendarController
    {
        return new CalendarController($this->kit, $this->world->pages($this->names, perPage: $this->perPage), $this->world->calendar, $this->world->planner, $this->world->rights, $this->world->access, $this->world->feeds, $this->world->time);
    }

    private function items(): ItemController
    {
        return new ItemController($this->kit, $this->world->pages($this->names), $this->world->calendar, $this->world->planner, $this->world->publications, $this->world->rights, $this->world->access, $this->world->time);
    }

    private function batchPages(): BatchController
    {
        return new BatchController($this->kit, $this->world->pages($this->names, perPage: $this->perPage), $this->world->calendar, $this->world->planner, $this->world->publications, $this->world->rights, $this->world->time);
    }
}
