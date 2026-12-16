<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\Service;

use Phil\LodgingBundle\Domain\ValueObject\Stay;

/**
 * The guests who room together: those who asked each other, and the guests linked to them the same way. A request one
 * guest made and the other did not is never honoured, so that nobody is put with a guest they did not ask for.
 */
final readonly class RoommateGroups
{
    public static function mutual(Stay $one, Stay $other): bool
    {
        return $one->asked($other->guest) && $other->asked($one->guest);
    }

    /**
     * The groups of two or more guests, each in guest identifier order, the groups in the order of their first guest. A
     * group larger than the largest room is not formed: its guests are planned one by one, and which of them share a
     * room is the coordinator's call.
     *
     * @param array<Stay> $stays
     *
     * @return list<non-empty-list<non-empty-string>>
     */
    public function of(array $stays, int $largestRoom): array
    {
        $byGuest = [];

        foreach ($stays as $stay) {
            $byGuest[$stay->guest] = $stay;
        }

        ksort($byGuest, \SORT_STRING);
        $seen = [];
        $groups = [];

        foreach ($byGuest as $guest => $stay) {
            if (\in_array($guest, $seen, true)) {
                continue;
            }

            $seen[] = $guest;
            $group = [];
            $queue = [$stay];

            while (null !== ($current = array_shift($queue))) {
                $group[] = $current->guest;

                foreach ($current->roommates as $other) {
                    if (!\in_array($other, $seen, true) && isset($byGuest[$other]) && self::mutual($current, $byGuest[$other])) {
                        $seen[] = $other;
                        $queue[] = $byGuest[$other];
                    }
                }
            }

            if (\count($group) > 1 && \count($group) <= $largestRoom) {
                sort($group, \SORT_STRING);
                $groups[] = $group;
            }
        }

        return $groups;
    }
}
