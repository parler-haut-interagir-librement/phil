<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Phil\UserLists\Exception\UserListsExceptionInterface;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\UserListsBundle\Application\MemberCard;
use Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused;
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
 * What the pages share: who reads them, the check of a form, the names of the members and the rendering.
 *
 * Every page is kept out of caches and of search engines: a shared list names people who were never told of it.
 */
final readonly class Pages
{
    public const string TOKEN_ID = 'phil_user_lists';

    public const array HEADERS = ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

    public function __construct(
        private UserLists $lists,
        private CurrentMemberInterface $current,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout,
        private ?MemberDirectoryInterface $directory = null,
    ) {
    }

    /**
     * @throws AccessDeniedException when nobody is signed in
     */
    public function member(): string
    {
        return $this->current->current() ?? throw new AccessDeniedException('Sign in to keep lists.');
    }

    public function viewer(): ?string
    {
        return $this->current->current();
    }

    /**
     * The list as the viewer may see it; someone else's private list reads as no list.
     *
     * @throws NotFoundHttpException
     */
    public function visible(?string $viewer, string $list): UserList
    {
        try {
            return $this->lists->get($viewer, $list);
        } catch (UserListsExceptionInterface) {
            throw new NotFoundHttpException('No such list.');
        }
    }

    /**
     * One of the member's own lists.
     *
     * @throws NotFoundHttpException when it is someone else's, shared or not
     */
    public function own(string $member, string $list): UserList
    {
        $found = $this->visible($member, $list);

        return $found->owner === $member ? $found : throw new NotFoundHttpException('No such list.');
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
     * The members with their name and their profile, in the order given: by their identifier when the application gives
     * no card. What someone else than the list's owner reads leaves out whom the directory leaves out: an identifier would
     * still say who is on the list.
     *
     * @param list<string> $members
     * @param bool         $everyone whether a member the directory leaves out is given by their identifier
     *
     * @return list<array{id: string, name: string, url: ?string}>
     */
    public function describe(array $members, ?string $viewer, bool $everyone = true): array
    {
        $described = [];

        foreach (array_chunk($members, MemberDirectoryInterface::MAX_MEMBERS) as $some) {
            $cards = $this->directory?->cards($some, $viewer) ?? [];

            foreach ($some as $member) {
                $card = $cards[$member] ?? null;

                if (!$everyone && !$card instanceof MemberCard && $this->directory instanceof MemberDirectoryInterface) {
                    continue;
                }

                $described[] = ['id' => $member, 'name' => $card->name ?? $member, 'url' => $card?->url];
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
     */
    public function render(string $template, array $parameters, ?ChangeRefused $error = null): Response
    {
        return new Response($this->twig->render('@PhilUserLists/'.$template.'.html.twig', $parameters + [
            'layout' => $this->layout,
            // A visitor has no form to send, and a token would open them a session.
            'token' => null === $this->current->current() ? null : $this->tokens->getToken(self::TOKEN_ID)->getValue(),
            'error' => $error instanceof ChangeRefused ? ['message' => $error->getMessage(), 'parameters' => $error->parameters, 'field' => $error->field] : null,
        ]), $error instanceof ChangeRefused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK, self::HEADERS);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function redirect(string $route, array $parameters = []): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER, self::HEADERS);
    }
}
