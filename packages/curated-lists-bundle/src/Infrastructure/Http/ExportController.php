<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A list to take away, as Markdown or OPML, for whoever may see it: always an attachment, never shown by the browser.
 */
final readonly class ExportController
{
    public const string ROUTE = 'phil_curated_lists_export';

    public function __construct(
        private Pages $pages,
        private MarkdownExport $markdown,
        private OpmlExport $opml,
    ) {
    }

    public function __invoke(string $list, string $format): Response
    {
        $viewer = $this->pages->viewer();
        $found = $this->pages->visible($viewer, $list);
        $entries = $this->pages->entries($viewer, $found);

        [$type, $content] = match ($format) {
            'md' => ['text/markdown', $this->markdown->render($found, $entries)],
            'opml' => ['text/x-opml', $this->opml->render($found, $entries)],
            default => throw new NotFoundHttpException('No such export.'),
        };

        return new Response($content, Response::HTTP_OK, Pages::HEADERS + [
            'Content-Type' => $type.'; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, \sprintf('list-%s.%s', $found->id, $format)),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
