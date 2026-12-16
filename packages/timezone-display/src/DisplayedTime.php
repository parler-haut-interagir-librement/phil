<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay;

/**
 * What the server writes of a time: the time shown, the visitor's own beside it for an in-person event, and the
 * attributes of the `<time>` element whose controller rewrites them in the browser's zone.
 */
final readonly class DisplayedTime
{
    /**
     * @param string                $datetime   the instant in UTC, ISO 8601, for the `datetime` attribute
     * @param FormattedTime         $shown      the event's time at its venue, or the visitor's time
     * @param FormattedTime|null    $visitor    for an in-person event, the time in the visitor's zone when its offset
     *                                          differs from the venue's at that instant
     * @param array<string, string> $attributes the attributes of the `<time>` element, `datetime` among them, to escape
     */
    public function __construct(
        public string $datetime,
        public FormattedTime $shown,
        public ?FormattedTime $visitor,
        public array $attributes,
    ) {
    }
}
