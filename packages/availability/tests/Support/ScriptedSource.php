<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Support;

use Override;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayFeed;
use Throwable;

/**
 * A source that answers what the test sets for each feed, and tells which feeds were read.
 */
final class ScriptedSource implements HolidaySource
{
    /** @var list<string> */
    public array $read = [];

    /**
     * @param array<string, list<HolidayEvent>|Throwable> $answers by feed
     */
    public function __construct(
        public array $answers = [],
    ) {
    }

    #[Override]
    public function read(HolidayFeed $feed): array
    {
        $this->read[] = $feed->id;
        $answer = $this->answers[$feed->id] ?? [];

        return $answer instanceof Throwable ? throw $answer : $answer;
    }
}
