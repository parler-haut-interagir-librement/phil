<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\ValueObject;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Rules;

/**
 * A period of a timeline, with its start and its end, or no end while it lasts. An era of a thread holds only the
 * entries of that thread; an era without one holds the entries of every thread.
 */
final readonly class Era
{
    public string $id;

    public string $title;

    public ?string $thread;

    public function __construct(string $id, string $title, public FuzzyDate $start, public ?FuzzyDate $end = null, ?string $thread = null)
    {
        $this->id = Rules::id($id, 'an era');
        $this->title = Rules::text($title, Rules::MAX_TITLE_LENGTH, 'the title of an era');
        $this->thread = null === $thread ? null : Rules::id($thread, 'the thread of an era');

        if ($end instanceof FuzzyDate && $end->lastMinute() < $start->firstMinute()) {
            throw InvalidTimeline::because(\sprintf('The era "%s" ends before it starts.', $id));
        }
    }

    /**
     * Whether an entry falls in the era: its thread is the era's, when the era has one, and its date starts
     * between the era's first minute and the last minute of its end.
     */
    public function holds(Entry $entry): bool
    {
        if (null !== $this->thread && $this->thread !== $entry->thread) {
            return false;
        }

        $minute = $entry->date->sortKey();

        return $minute >= $this->start->firstMinute() && (!$this->end instanceof FuzzyDate || $minute <= $this->end->lastMinute());
    }
}
