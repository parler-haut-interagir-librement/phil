<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application\Frab;

use DateTimeZone;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\ValueObject\Text;

/**
 * What a frab schedule says of the convention itself; the programme gives the rest.
 */
final readonly class FrabConference
{
    /** @var non-empty-string */
    public string $acronym;

    /** @var non-empty-string */
    public string $title;

    /**
     * @param DateTimeZone $timezone the convention's: its days begin at midnight there
     * @param string       $version  the schedule's version, which readers compare to know they are behind
     * @param string|null  $baseUrl  the address the schedule is published at
     * @param string       $type     the type of every event, `game` by default
     */
    public function __construct(
        string $acronym,
        string $title,
        public DateTimeZone $timezone,
        public string $version = '1',
        public ?string $baseUrl = null,
        public string $type = 'game',
    ) {
        $this->title = Text::name($title, 200, 'title of the convention');
        $acronym = Text::name($acronym, 50, 'acronym of the convention');

        if (1 !== preg_match('/^[A-Za-z0-9_-]+$/', $acronym)) {
            throw InvalidProgramme::because('The acronym of the convention is made of letters, digits, "-" and "_".');
        }

        $this->acronym = $acronym;
    }
}
