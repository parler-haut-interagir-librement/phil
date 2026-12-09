<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\ValueObject;

use Phil\TimelineBundle\Domain\Rules;

/**
 * A line of a timeline that runs beside the others: a person, a project, a country.
 */
final readonly class Thread
{
    public string $id;

    public string $label;

    public function __construct(string $id, string $label)
    {
        $this->id = Rules::id($id, 'a thread');
        $this->label = Rules::text($label, Rules::MAX_TITLE_LENGTH, 'the label of a thread');
    }
}
