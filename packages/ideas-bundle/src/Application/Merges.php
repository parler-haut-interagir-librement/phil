<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaMerged;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Merging a duplicate into the idea it repeats. Its supports move once per member: a member who supports both keeps
 * one support, and the author of the idea gains none of their own; the moved supports are active only while that idea
 * is considered. The ideas already merged into the duplicate point to that idea too, so that a merged idea always sits
 * one step from the idea to show. Neither an idea already merged, nor an idea of an open consultation, nor two ideas of
 * different boards are merged. IdeaMerged lets the application move the followers. The service holds no state between
 * calls.
 */
final readonly class Merges
{
    public function __construct(
        private IdeaBox $box,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Merges the duplicate into the idea, and returns the idea with its new count. A moderator.
     *
     * @throws ActionNotAllowed
     * @throws IdeaNotFound     when one of them does not exist, or the idea was deleted meanwhile
     */
    public function merge(string $member, string $duplicateId, string $intoId): Idea
    {
        $member = Identifier::member($member);
        $duplicate = $this->box->liveIdea($duplicateId);
        $into = $this->box->liveIdea($intoId);

        if ($duplicate->id() === $into->id()) {
            throw ActionNotAllowed::because('An idea is not merged into itself.');
        }

        if ($duplicate->board() !== $into->board()) {
            throw ActionNotAllowed::because('Two ideas of different boards are not merged.');
        }

        $this->box->moderator($member, $duplicate->board(), 'merges ideas');
        $this->box->outsideConsultations($duplicate, 'merged');
        $this->box->outsideConsultations($into, 'merged');

        $now = $this->clock->now();
        $from = $duplicate->status();
        $this->box->repository->moveSupports($duplicate->id(), $into->id(), $into->author(), $into->status()->isConsidered());
        $this->box->repository->retarget($duplicate->id(), $into->id());

        $duplicate->mergeInto($into->id(), $now);
        $this->box->repository->save($duplicate);
        $this->box->repository->saveUpdate(new IdeaUpdate(new Ulid()->toBase32(), $duplicate->id(), $member, $from, IdeaStatus::Merged, null, $now));

        $merged = $this->box->recount($into, $now, $this->events, active: true) ?? throw IdeaNotFound::of($intoId);
        $this->events?->dispatch(new IdeaMerged($duplicate->id(), $into->id()));

        return $merged;
    }
}
