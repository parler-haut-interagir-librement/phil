<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Http;

use DateTimeImmutable;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Application\ItemInput;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\IdeaContent;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Text;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A new item, and the page of an item, whose forms say in `action` what they do.
 */
final readonly class ItemController
{
    private const array ACTIONS = ['save', 'state', 'join', 'start', 'leave'];

    private const array FIELDS = ['title', 'content', 'locale', 'author', 'section', 'publish_at'];

    /** How many batches the page offers to join. */
    private const int CHOICES = 100;

    public function __construct(
        private PageKit $kit,
        private CalendarPages $pages,
        private CalendarRepository $calendar,
        private EditorialPlanner $planner,
        private Publications $publications,
        private EditorialRights $rights,
        private CalendarAccess $access,
        private LocalTime $time,
    ) {
    }

    /**
     * The form of a new item, its fields filled from the address: `?content=article:42&title=…&date=2026-05-04`.
     */
    public function create(Request $request): Response
    {
        $this->kit->open();

        if (!$this->access->mayPlan()) {
            throw new AccessDeniedHttpException();
        }

        if (!$request->isMethod('POST')) {
            $fields = $this->fields($request->query->all());
            $fields['publish_at'] = $this->suggested($request->query->getString('date'));
            $fields['locale'] = '' === $fields['locale'] ? strtr($request->getLocale(), '_', '-') : $fields['locale'];
            $fields['author'] = '' === $fields['author'] ? $this->self() : $fields['author'];

            return $this->form($fields);
        }

        $fields = $this->fields($request->request->all());

        try {
            $this->kit->check($request);
            $item = $this->planner->plan($this->input($fields), fn (PlannedItem $new) => $this->refuseUnless($this->rights->mayAdd($new)));
        } catch (InputRefused $inputRefused) {
            return $this->form($fields, $inputRefused);
        }

        return $this->kit->redirect('phil_editorial_item', ['id' => $item->id, 'done' => 'created']);
    }

    public function item(Request $request, string $id): Response
    {
        $this->kit->open();
        $entity = $this->find($id);

        if (!$request->isMethod('POST')) {
            $done = $request->query->getString('done');

            return $this->show($entity, done: \in_array($done, ['created', ...self::ACTIONS], true) ? $done : null);
        }

        $action = $request->request->getString('action');

        try {
            $this->kit->check($request);
            $this->act($action, $entity, $request);
        } catch (NotFound) {
            throw new NotFoundHttpException();
        } catch (InputRefused $refused) {
            return $this->show(
                $this->find($id),
                'save' === $action ? $this->fields($request->request->all()) : null,
                // Sent again as it is, a stale form is refused again, never forced.
                'save' === $action ? $request->request->getInt('revision') : null,
                $refused,
            );
        }

        return 'remove' === $action ? $this->kit->redirect('phil_editorial_calendar', ['done' => 'remove']) : $this->kit->redirect('phil_editorial_item', ['id' => $entity->id, 'done' => $action]);
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function act(string $action, EditorialItem $entity, Request $request): void
    {
        $fields = $request->request;
        $item = $entity->item();
        $revision = $fields->getInt('revision');
        // Read before its items: the planner then refuses what was checked on fewer of them.
        $of = null === $entity->batch() ? null : $this->calendar->batch($entity->batch())?->revision();

        if ('state' === $action) {
            $state = ItemState::tryFrom($fields->getString('state')) ?? throw new BadRequestHttpException();
            $this->refuseUnless($this->rights->mayMoveTo($item, $state) && (ItemState::Withdrawn !== $state || $this->rights->mayLeaveBatch($this->members($entity->batch()))));
            $this->refuseStale($revision, $entity);

            if (ItemState::Published === $state) {
                $this->publications->publishItem($item->id, $revision);
            } else {
                $this->planner->moveTo($item->id, $revision, $state, $of);
            }

            return;
        }

        $this->refuseUnless($this->rights->mayChange($item) && (!\in_array($action, ['leave', 'remove'], true) || $this->rights->mayLeaveBatch($this->members($entity->batch()))));
        // The rights were checked on this revision: the same one is changed, or none.
        $this->refuseStale($revision, $entity);

        match ($action) {
            'save' => $this->planner->edit($item->id, $revision, $this->input($this->fields($fields->all()), $item), fn (PlannedItem $was, PlannedItem $edited) => $this->refuseUnless($this->rights->mayReplace($was, $edited))),
            'join' => $this->join($item, $revision, $fields->getString('batch')),
            'start' => $this->planner->startBatch($fields->getString('batch_title'), $this->time->read($fields->getString('batch_at')), $item->id, $revision),
            'leave' => $this->planner->leaveBatch($item->id, $revision, $of),
            'remove' => $fields->getBoolean('confirm') ? $this->planner->remove($item->id, $revision, $of) : throw InputRefused::because(Refusal::Confirmation),
            default => throw new BadRequestHttpException(),
        };
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    private function join(PlannedItem $item, int $revision, string $batch): void
    {
        $of = $this->calendar->batch($batch)?->revision() ?? throw NotFound::batch();
        $this->refuseUnless($this->rights->mayChangeBatch($this->members($batch)));
        $this->planner->joinBatch($item->id, $revision, $batch, $of);
    }

    /**
     * @return list<PlannedItem> the items of a batch, or none
     */
    private function members(?string $batch): array
    {
        return null === $batch ? [] : array_map(static fn (EditorialItem $member): PlannedItem => $member->item(), $this->calendar->itemsOf($batch));
    }

    private function find(string $id): EditorialItem
    {
        return $this->calendar->item($id) ?? throw new NotFoundHttpException();
    }

    private function refuseUnless(bool $allowed): void
    {
        if (!$allowed) {
            throw new AccessDeniedHttpException();
        }
    }

    /**
     * @throws InputRefused
     */
    private function refuseStale(int $revision, EditorialItem $entity): void
    {
        if ($revision !== $entity->revision()) {
            throw InputRefused::because(Refusal::Stale);
        }
    }

    /**
     * @param array<string, string> $fields
     */
    private function form(array $fields, ?InputRefused $refused = null): Response
    {
        return $this->kit->page('new', ['fields' => $fields, 'authors' => $this->pages->authorChoices(), 'zone' => $this->time->zone->getName()], $refused);
    }

    /**
     * @param array<string, string>|null $typed    what was typed, shown again after a refusal
     * @param int|null                   $revision the revision it was typed on
     */
    private function show(EditorialItem $entity, ?array $typed = null, ?int $revision = null, ?InputRefused $refused = null, ?string $done = null): Response
    {
        $item = $entity->item();
        $batch = null === $entity->batch() ? null : $this->calendar->batch($entity->batch());
        $members = $this->members($entity->batch());
        $mayChange = $this->rights->mayChange($item);

        return $this->kit->page('item', [
            'item' => $item,
            'moment' => $batch instanceof EditorialBatch ? $batch->publishAt() : $item->publishAt,
            'revision' => $entity->revision(),
            'typed_revision' => $revision ?? $entity->revision(),
            'fields' => $typed ?? [
                'title' => $item->title,
                'content' => IdeaContent::is($item->content) ? '' : $item->content->toString(),
                'locale' => $item->locale,
                'author' => $item->author->value,
                'section' => $item->section ?? '',
                'publish_at' => $this->time->field($item->publishAt),
            ],
            'authors' => $this->pages->authorChoices(),
            'batch' => $batch,
            'batches' => $mayChange && !$batch instanceof EditorialBatch && $item->state->isPending() ? $this->calendar->openBatches(self::CHOICES) : [],
            'next' => $this->rights->nextStates($item, $members),
            'may_change' => $mayChange,
            'may_leave' => $mayChange && $this->rights->mayLeaveBatch($members),
            'spent' => $this->publications->isSpent($entity->attempts()),
            'automatic' => $this->publications->isAutomatic(),
            'names' => $this->pages,
            'zone' => $this->time->zone->getName(),
            'done' => $done,
        ], $refused);
    }

    /**
     * @param array<string, string> $fields
     *
     * @throws InputRefused
     */
    private function input(array $fields, ?PlannedItem $shown = null): ItemInput
    {
        return new ItemInput($fields['title'], $fields['locale'], $fields['author'], $fields['content'], $this->time->read($fields['publish_at'], $shown?->publishAt), $fields['section']);
    }

    /**
     * The account signed in as an author, when its identifier can be one.
     */
    private function self(): string
    {
        try {
            return Text::author((string) $this->access->person())->value;
        } catch (InputRefused) {
            return '';
        }
    }

    private function suggested(string $day): string
    {
        $moment = $this->time->day($day);

        return $moment instanceof DateTimeImmutable ? $this->time->field($moment->setTime(9, 0)) : '';
    }

    /**
     * @param array<array-key, mixed> $given
     *
     * @return array{title: string, content: string, locale: string, author: string, section: string, publish_at: string}
     */
    private function fields(array $given): array
    {
        $fields = [];

        foreach (self::FIELDS as $field) {
            $value = $given[$field] ?? '';
            $fields[$field] = \is_string($value) ? $value : '';
        }

        return $fields;
    }
}
