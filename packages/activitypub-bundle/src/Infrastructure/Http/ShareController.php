<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\ShareLink;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * `/share-to-fediverse?url=&title=`: asks a reader for their server, then shows them the link that shares the page from
 * it. The site never redirects there by itself, so that nobody can make its address lead elsewhere, and keeps nothing of
 * what the reader typed: the server comes by POST, since an address stays in the logs and in the history.
 */
final readonly class ShareController
{
    public const string ROUTE = 'phil_activitypub_share';

    public const string LAYOUT = '@PhilActivitypub/layout.html.twig';

    public function __construct(
        private ShareLink $links,
        private Environment $twig,
        private string $layout = self::LAYOUT,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $page = $this->links->page($this->text($request->query->all(), 'url'));

        if (!$page instanceof Address) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $title = mb_substr(trim($this->text($request->query->all(), 'title')), 0, ShareLink::MAX_TITLE_LENGTH);
        $server = mb_substr(trim($this->text($request->request->all(), 'server')), 0, 255);
        $link = '' === $server ? null : $this->links->to($server, $page, $title);
        $refused = '' !== $server && null === $link;

        return new Response($this->twig->render('@PhilActivitypub/share.html.twig', [
            'activitypub_layout' => $this->layout,
            'page' => $page->value,
            'title' => $title,
            'server' => $server,
            'link' => $link,
            'refused' => $refused,
        ]), $refused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    private function text(array $fields, string $name): string
    {
        $value = $fields[$name] ?? null;

        return \is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }
}
