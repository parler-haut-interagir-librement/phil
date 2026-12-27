<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Integration\Notifications;

use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\RoadmapBundle\Application\RoadmapDesk;
use Phil\RoadmapBundle\Domain\Event\IdeaLinked;
use Phil\RoadmapBundle\Domain\Event\ItemDropped;
use Phil\RoadmapBundle\Domain\Event\ItemMoved;
use Phil\RoadmapBundle\Domain\Event\ItemShipped;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;

/**
 * Tells the authors of the ideas linked to an item, through phil/notifications-bundle, where the item stands: their
 * idea put on the roadmap, the item moved to another column, shipped or dropped. Each author is told once per change,
 * however many of their ideas the item holds; the stand-in of erased accounts is never told.
 *
 * The notification is about the item (`phil_roadmap.item`) and carries identifiers only: the idea linked, or the
 * columns left and reached. The editor is not named: the events of the roadmap do not carry them.
 */
final readonly class NotifyIdeaAuthors
{
    public const string LINKED = 'phil_roadmap.idea_linked';

    public const string MOVED = 'phil_roadmap.item_moved';

    public const string SHIPPED = 'phil_roadmap.item_shipped';

    public const string DROPPED = 'phil_roadmap.item_dropped';

    public const string SUBJECT = 'phil_roadmap.item';

    public function __construct(
        private RoadmapDesk $desk,
        private Notifications $notifications,
        private string $standIn = IdeasMaintenance::STAND_IN,
    ) {
    }

    public function onLinked(IdeaLinked $event): void
    {
        $this->tell(self::LINKED, $event->itemId, [$event->ideaId], ['idea' => $event->ideaId]);
    }

    public function onMoved(ItemMoved $event): void
    {
        $ideaIds = array_map(static fn (IdeaLink $link): string => $link->ideaId(), $this->desk->repository->linksOf($event->itemId, RoadmapDesk::MAX_LINKS));

        $this->tell(self::MOVED, $event->itemId, $ideaIds, ['from' => $event->from, 'to' => $event->to]);
    }

    public function onShipped(ItemShipped $event): void
    {
        $this->tell(self::SHIPPED, $event->itemId, $event->ideaIds);
    }

    public function onDropped(ItemDropped $event): void
    {
        $this->tell(self::DROPPED, $event->itemId, $event->ideaIds);
    }

    /**
     * The types the bundle declares to phil/notifications-bundle, by key: on the site's centre and by e-mail, a move of
     * low importance, since an item may change columns often.
     *
     * @return array<string, array{channels: list<string>, importance: string}>
     */
    public static function types(): array
    {
        return [
            self::LINKED => ['channels' => ['site', 'email'], 'importance' => 'medium'],
            self::MOVED => ['channels' => ['site'], 'importance' => 'low'],
            self::SHIPPED => ['channels' => ['site', 'email'], 'importance' => 'medium'],
            self::DROPPED => ['channels' => ['site', 'email'], 'importance' => 'medium'],
        ];
    }

    /**
     * @param list<string>              $ideaIds
     * @param array<string, int|string> $data
     */
    private function tell(string $type, string $itemId, array $ideaIds, array $data = []): void
    {
        $authors = [];

        foreach ($ideaIds as $ideaId) {
            $idea = $this->desk->ideas->find($ideaId);

            // Strict, since "10" and "1e1" are two members that a loose comparison would take for one.
            if ($idea instanceof Idea && $idea->author() !== $this->standIn && !\in_array($idea->author(), $authors, true)) {
                $authors[] = $idea->author();
            }
        }

        // One notification each: an identifier phil/notifications-bundle refuses silences its author alone.
        foreach ($authors as $author) {
            try {
                $this->notifications->send($type, [$author], new SubjectReference(self::SUBJECT, $itemId), $data);
            } catch (InvalidNotification) {
                // The roadmap has changed already, and the other authors are still to be told.
            }
        }
    }
}
