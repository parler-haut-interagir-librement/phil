<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationUi\Application\ReviewQueue;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The segments waiting for someone in a language, from every content. One is approved without leaving the list.
 */
final readonly class QueueController
{
    public function __construct(
        private Pages $pages,
        private ReviewQueue $queue,
    ) {
    }

    public function __invoke(Request $request, string $language): Response
    {
        $target = $this->pages->language($language);
        $filter = QueueFilter::tryFrom($request->query->getString('filter', QueueFilter::ToReview->value)) ?? throw new NotFoundHttpException('There is no such list.');
        $from = max(0, $request->query->getInt('from'));
        $skip = max(0, $request->query->getInt('skip'));
        $page = $this->queue->page($target, $filter, $from, $skip);
        $reviewed = [];

        foreach ($page->views as $view) {
            $reviewed[$view->document->reference] ??= $this->pages->canReview($view->document->reference, $target);
        }

        return $this->pages->render($request, 'queue.html.twig', [
            'language' => $target,
            'filter' => $filter,
            'filters' => QueueFilter::cases(),
            'page' => $page,
            'can_review' => $reviewed,
            'is_first' => 0 === $from && 0 === $skip,
            'place' => ['filter' => $filter->value, 'from' => $from, 'skip' => $skip],
            'done' => $request->query->getBoolean('done'),
            'return' => $this->pages->url(Routes::QUEUE, ['language' => $target->value, 'filter' => $filter->value, 'from' => $from, 'skip' => $skip]),
        ]);
    }
}
