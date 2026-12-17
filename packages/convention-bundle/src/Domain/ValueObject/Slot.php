<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\ValueObject;

use Phil\Reservation\Interval;

/**
 * A slot of the programme, a span of time sessions are scheduled in: *Saturday morning*, *9 h to 13 h*.
 */
final readonly class Slot
{
    /** @var non-empty-string */
    public string $id;

    /** @var non-empty-string */
    public string $name;

    /**
     * @param Interval $interval its start and its end, in the time zone of the convention
     */
    public function __construct(
        string $id,
        string $name,
        public Interval $interval,
    ) {
        $this->id = Text::id($id, 'a slot');
        $this->name = Text::name($name, 200, 'name of a slot');
    }
}
