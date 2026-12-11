<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Shifts;

use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Coverage\VolunteerNames;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\Roster;

/**
 * Reads the coverage of phil/shifts rosters as posts: a shift's places, the confirmed volunteers who fill them, and
 * whether it is critical. The reserve and the interested fill no place.
 */
final readonly class RosterPosts
{
    /**
     * @param ?VolunteerNames $names the names a screen may show; none without it
     */
    public function __construct(
        private ?VolunteerNames $names = null,
    ) {
    }

    /**
     * @param iterable<Roster> $rosters
     *
     * @return list<Post>
     */
    public function posts(iterable $rosters): array
    {
        $posts = [];

        foreach ($rosters as $roster) {
            $shift = $roster->shift;
            $confirmed = $roster->confirmed();
            $names = $this->names instanceof VolunteerNames ? $this->names($this->names, $confirmed) : [];
            $posts[] = new Post($shift->id, $shift->title, $shift->startsAt, $shift->endsAt, $shift->capacity, \count($confirmed), $shift->critical, $shift->location, $names);
        }

        return $posts;
    }

    /**
     * @param list<Place> $places
     *
     * @return list<string>
     */
    private function names(VolunteerNames $names, array $places): array
    {
        $shown = [];

        foreach ($places as $place) {
            $name = $names->nameOf($place->volunteer);

            if (null !== $name && '' !== $name) {
                $shown[] = $name;
            }
        }

        return $shown;
    }
}
