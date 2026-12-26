<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Http;

use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\CalendarQuery;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\EditorialRights;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Text;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The calendar by day, week or month, the items without a moment, and the move of an item to another day.
 */
final readonly class CalendarController
{
    public function __construct(
        private PageKit $kit,
        private CalendarPages $pages,
        private CalendarRepository $calendar,
        private EditorialPlanner $planner,
        private EditorialRights $rights,
        private CalendarAccess $access,
        private EditorialFeeds $feeds,
        private LocalTime $time,
    ) {
    }

    public function calendar(Request $request): Response
    {
        $this->kit->open();

        return $this->show($this->query($request->query->all()), done: match ($request->query->getString('done')) {
            'move' => 'move',
            'remove' => 'remove',
            default => null,
        });
    }

    /**
     * Moves an item to the `day` posted, then shows the period it was moved from.
     */
    public function move(Request $request): Response
    {
        $this->kit->open();
        $query = $this->query($request->request->all());
        $entity = $this->calendar->item($request->request->getString('item'));

        if (!$entity instanceof EditorialItem) {
            throw new NotFoundHttpException();
        }

        if (!$this->rights->mayChange($entity->item())) {
            throw new AccessDeniedHttpException();
        }

        try {
            $this->kit->check($request);
            $this->planner->moveToDay($entity->id, $this->revision($request, $entity->revision()), $request->request->getString('day'));
        } catch (NotFound) {
            throw new NotFoundHttpException();
        } catch (InputRefused $refused) {
            return $this->show($query, $refused);
        }

        return $this->kit->redirect('phil_editorial_calendar', [...$query->parameters(), 'done' => 'move']);
    }

    public function unplaced(Request $request): Response
    {
        $this->kit->open();
        $total = $this->calendar->countUnplaced();
        $last = $this->pages->lastPage($total);
        $page = min(max(1, $request->query->getInt('page')), $last);

        return $this->kit->page('unplaced', [
            'items' => array_map(static fn (EditorialItem $entity): PlannedItem => $entity->item(), $this->calendar->unplaced($this->pages->perPage, ($page - 1) * $this->pages->perPage)),
            'total' => $total,
            'page' => $page,
            'pages' => $last,
            'names' => $this->pages,
            'may_plan' => $this->access->mayPlan(),
        ]);
    }

    /**
     * The revision posted, when it is the one whose rights were just checked.
     *
     * @throws InputRefused
     */
    private function revision(Request $request, int $current): int
    {
        return $request->request->getInt('revision') === $current ? $current : throw InputRefused::because(Refusal::Stale);
    }

    private function show(CalendarQuery $query, ?InputRefused $refused = null, ?string $done = null): Response
    {
        $page = $this->pages->calendar($query);

        return $this->kit->page('calendar', [
            'calendar' => $page,
            'names' => $this->pages,
            'rights' => $this->rights,
            'states' => ItemState::cases(),
            'may_plan' => $this->access->mayPlan(),
            'feed' => $this->feeds->isEnabled(),
            'done' => $done,
        ], $refused);
    }

    /**
     * What is asked for, a value that means nothing read as none.
     *
     * @param array<array-key, mixed> $fields
     */
    private function query(array $fields): CalendarQuery
    {
        $view = $this->text($fields, 'view');
        $author = null;
        $section = null;

        try {
            $author = '' === $this->text($fields, 'author') ? null : Text::author($this->text($fields, 'author'));
            $section = Text::section($this->text($fields, 'section'));
        } catch (InputRefused) {
            // The form shows the filter as it is applied.
        }

        return new CalendarQuery(
            match ($view) {
                'day', 'week' => $view,
                default => 'month',
            },
            $this->time->day($this->text($fields, 'date')) ?? $this->pages->today(),
            $author,
            $section,
            ItemState::tryFrom($this->text($fields, 'state')),
        );
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    private function text(array $fields, string $name): string
    {
        $value = $fields[$name] ?? '';

        return \is_string($value) ? $value : '';
    }
}
