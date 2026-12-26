<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Http;

use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The batches still to publish, and the page of a batch, whose forms say in `action` what they do. A batch starts from
 * the page of its first item.
 */
final readonly class BatchController
{
    private const array ACTIONS = ['save', 'publish'];

    public function __construct(
        private PageKit $kit,
        private CalendarPages $pages,
        private CalendarRepository $calendar,
        private EditorialPlanner $planner,
        private Publications $publications,
        private EditorialRights $rights,
        private LocalTime $time,
    ) {
    }

    public function batches(Request $request): Response
    {
        $this->kit->open();
        $total = $this->calendar->countOpenBatches();
        $last = $this->pages->lastPage($total);
        $page = min(max(1, $request->query->getInt('page', 1)), $last);

        return $this->kit->page('batches', [
            'batches' => $this->calendar->openBatches($this->pages->perPage, ($page - 1) * $this->pages->perPage),
            'total' => $total,
            'page' => $page,
            'pages' => $last,
            'zone' => $this->time->zone->getName(),
            'removed' => 'remove' === $request->query->getString('done'),
        ]);
    }

    public function batch(Request $request, string $id): Response
    {
        $this->kit->open();
        $batch = $this->find($id);

        if (!$request->isMethod('POST')) {
            $done = $request->query->getString('done');

            return $this->show($batch, done: \in_array($done, self::ACTIONS, true) ? $done : null);
        }

        $action = $request->request->getString('action');

        try {
            $this->kit->check($request);
            $this->act($action, $batch, $request);
        } catch (NotFound) {
            throw new NotFoundHttpException();
        } catch (InputRefused $refused) {
            $typed = 'save' === $action ? ['title' => $request->request->getString('title'), 'publish_at' => $request->request->getString('publish_at')] : null;

            return $this->show($this->find($id), $typed, null === $typed ? null : $request->request->getInt('revision'), $refused);
        }

        return 'remove' === $action ? $this->kit->redirect('phil_editorial_batches', ['done' => 'remove']) : $this->kit->redirect('phil_editorial_batch', ['id' => $batch->id, 'done' => $action]);
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function act(string $action, EditorialBatch $batch, Request $request): void
    {
        $fields = $request->request;
        $items = $this->items($batch);

        if (!('publish' === $action ? $this->rights->mayPublishBatch($items) : $this->rights->mayChangeBatch($items))) {
            throw new AccessDeniedHttpException();
        }

        $revision = $fields->getInt('revision');

        // The rights were checked on this revision: the same one is changed, or none.
        if ($revision !== $batch->revision()) {
            throw InputRefused::because(Refusal::Stale);
        }

        match ($action) {
            'save' => $this->planner->changeBatch($batch->id, $revision, $fields->getString('title'), $this->time->read($fields->getString('publish_at'), $batch->publishAt())),
            'publish' => $this->publications->publishBatch($batch->id, $revision),
            'remove' => $fields->getBoolean('confirm') ? $this->planner->removeBatch($batch->id, $revision) : throw InputRefused::because(Refusal::Confirmation),
            default => throw new BadRequestHttpException(),
        };
    }

    /**
     * @param array{title: string, publish_at: string}|null $typed    what was typed, shown again after a refusal
     * @param int|null                                      $revision the revision it was typed on
     */
    private function show(EditorialBatch $batch, ?array $typed = null, ?int $revision = null, ?InputRefused $refused = null, ?string $done = null): Response
    {
        $items = $this->items($batch);
        $open = array_any($items, static fn (PlannedItem $item): bool => $item->state->isPending());

        return $this->kit->page('batch', [
            'batch' => $batch,
            'items' => $items,
            'revision' => $batch->revision(),
            'typed_revision' => $revision ?? $batch->revision(),
            'fields' => $typed ?? ['title' => $batch->title(), 'publish_at' => $this->time->field($batch->publishAt())],
            'may_change' => $open && $this->rights->mayChangeBatch($items),
            'may_publish' => $open && $this->rights->mayPublishBatch($items),
            'spent' => $this->publications->isSpent($batch->attempts()),
            'automatic' => $this->publications->isAutomatic(),
            'names' => $this->pages,
            'zone' => $this->time->zone->getName(),
            'done' => $done,
        ], $refused);
    }

    private function find(string $id): EditorialBatch
    {
        return $this->calendar->batch($id) ?? throw new NotFoundHttpException();
    }

    /**
     * @return list<PlannedItem>
     */
    private function items(EditorialBatch $batch): array
    {
        return array_map(static fn (EditorialItem $entity): PlannedItem => $entity->item(), $this->calendar->itemsOf($batch->id));
    }
}
