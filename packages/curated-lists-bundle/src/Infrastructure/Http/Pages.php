<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\CuratedListsExceptionInterface;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\CuratedListsBundle\Application\MemberCard;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * What the pages share: who reads them, the check of a form, the names of the members and of the items, the rendering.
 *
 * No page is kept in a cache: what it shows depends on who reads it. A search engine is told to leave them all, but the
 * public lists when the application opens them.
 */
final readonly class Pages
{
    public const string TOKEN_ID = 'phil_curated_lists';

    public const array HEADERS = ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

    public function __construct(
        private CuratedLists $lists,
        private CurrentMemberInterface $current,
        private ItemPresenterInterface $presenter,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout,
        private bool $indexed,
        private ?MemberDirectoryInterface $directory = null,
    ) {
    }

    /**
     * @throws AccessDeniedException when nobody is signed in
     */
    public function member(): string
    {
        return $this->current->current() ?? throw new AccessDeniedException('Sign in to curate lists.');
    }

    public function viewer(): ?string
    {
        return $this->current->current();
    }

    /**
     * The list as the viewer may see it; a private list they do not curate reads as no list.
     *
     * @throws NotFoundHttpException
     */
    public function visible(?string $viewer, string $list): CuratedList
    {
        try {
            return $this->lists->get($viewer, $list);
        } catch (CuratedListsExceptionInterface) {
            throw new NotFoundHttpException('No such list.');
        }
    }

    /**
     * @return list<Entry>
     *
     * @throws NotFoundHttpException when the list was deleted or closed to the viewer meanwhile
     */
    public function entries(?string $viewer, CuratedList $list): array
    {
        try {
            return $this->lists->entries($viewer, $list->id);
        } catch (CuratedListsExceptionInterface) {
            throw new NotFoundHttpException('No such list.');
        }
    }

    /**
     * An item the application shows the viewer.
     *
     * @return array{ItemRef, array{type: string, id: string, label: string, url: ?string}}
     *
     * @throws NotFoundHttpException when the presenter leaves it out
     */
    public function item(string $type, string $id): array
    {
        try {
            $item = new ItemRef($type, $id);
        } catch (InvalidCuratedList) {
            throw new NotFoundHttpException('No such item.');
        }

        $shown = $this->show($item) ?? throw new NotFoundHttpException('No such item.');

        return [$item, ['type' => $item->type, 'id' => $item->id] + $shown];
    }

    /**
     * @return array{label: string, url: ?string}|null null when the presenter leaves the item out
     */
    public function show(ItemRef $item): ?array
    {
        $view = $this->presenter->present($item);

        return $view instanceof ItemView ? ['label' => '' === $view->label ? $item->key() : $view->label, 'url' => $view->url] : null;
    }

    /**
     * @throws BadRequestHttpException when the form expired, or another site sent it
     */
    public function guard(Request $request): void
    {
        if ('cross-site' === $request->headers->get('Sec-Fetch-Site') || !$this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $request->request->getString('_token')))) {
            throw new BadRequestHttpException('The form expired: load the page again.');
        }
    }

    /**
     * The members with their name and their profile, by identifier. One the directory leaves out is given to the
     * curators by their identifier, and to nobody else: it would still say who has a hand in the list.
     *
     * @param list<string> $members
     *
     * @return array<array-key, array{id: string, name: string, url: ?string}>
     */
    public function describe(array $members, ?string $viewer, bool $everyone): array
    {
        $described = [];

        foreach (array_chunk(array_unique($members), MemberDirectoryInterface::MAX_MEMBERS) as $some) {
            $cards = $this->directory?->cards($some, $viewer) ?? [];

            foreach ($some as $member) {
                $card = $cards[$member] ?? null;

                if (!$everyone && !$card instanceof MemberCard && $this->directory instanceof MemberDirectoryInterface) {
                    continue;
                }

                $described[$member] = ['id' => $member, 'name' => $card->name ?? $member, 'url' => $card?->url];
            }
        }

        return $described;
    }

    /**
     * Whether the application knows the member, as far as it says: anyone without a directory.
     */
    public function knows(string $member, string $viewer): bool
    {
        return !$this->directory instanceof MemberDirectoryInterface || \array_key_exists($member, $this->directory->cards([$member], $viewer));
    }

    /**
     * @param array<string, mixed> $parameters
     * @param bool                 $public     whether the page is that of a public list
     */
    public function render(string $template, array $parameters, ?ChangeRefused $error = null, bool $public = false): Response
    {
        $headers = self::HEADERS;

        if ($public && $this->indexed) {
            unset($headers['X-Robots-Tag']);
        }

        return new Response($this->twig->render('@PhilCuratedLists/'.$template.'.html.twig', $parameters + [
            'layout' => $this->layout,
            // A visitor has no form to send, and a token would open them a session.
            'token' => null === $this->current->current() ? null : $this->tokens->getToken(self::TOKEN_ID)->getValue(),
            'error' => $error instanceof ChangeRefused ? ['message' => $error->getMessage(), 'parameters' => $error->parameters, 'field' => $error->field] : null,
        ]), $error instanceof ChangeRefused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK, $headers);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function redirect(string $route, array $parameters = []): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER, self::HEADERS);
    }
}
