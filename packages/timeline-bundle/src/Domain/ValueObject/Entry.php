<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\ValueObject;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Rules;

/**
 * A dated entry of a timeline: what happened, when, until when, on which thread, where, and the page that tells
 * more. Its identifier is unique among the entries of its source.
 */
final readonly class Entry
{
    public string $id;

    public string $title;

    public ?string $thread;

    public ?string $summary;

    public ?string $url;

    public function __construct(
        string $id,
        string $title,
        public FuzzyDate $date,
        public ?FuzzyDate $end = null,
        ?string $thread = null,
        ?string $summary = null,
        ?string $url = null,
        public ?Place $place = null,
    ) {
        $this->id = Rules::id($id, 'an entry');
        $this->title = Rules::text($title, Rules::MAX_TITLE_LENGTH, 'the title of an entry');
        $this->thread = null === $thread ? null : Rules::id($thread, 'the thread of an entry');
        $this->summary = null === $summary ? null : Rules::text($summary, Rules::MAX_SUMMARY_LENGTH, 'the summary of an entry');
        $this->url = null === $url ? null : Rules::url($url);

        if ($end instanceof FuzzyDate && $end->lastMinute() < $date->firstMinute()) {
            throw InvalidTimeline::because(\sprintf('The entry "%s" ends before it starts.', $id));
        }
    }
}
