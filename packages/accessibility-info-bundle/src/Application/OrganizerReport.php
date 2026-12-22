<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Application;

use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\Gap;
use Phil\AccessibilityInfo\View\Answer;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;

/**
 * What the organisers of a venue or an event have to act on: the pieces CAN-ASC-5.2.1 asks to publish that are
 * missing, and the needs the participants declared, set against what the information offers.
 */
final readonly class OrganizerReport
{
    /**
     * @param list<Gap>                     $gaps
     * @param list<NeedTally>               $tallies      the declared features, in the order of the cases of Feature
     * @param array<array-key, AccessNeeds> $participants
     */
    private function __construct(
        public array $gaps,
        public array $tallies,
        public int $supportPersons,
        public array $participants,
    ) {
    }

    /**
     * @param array<array-key, AccessNeeds> $needs the needs by participant
     */
    public static function of(AccessibilityInfo $info, array $needs): self
    {
        $counts = [];
        $supportPersons = 0;

        foreach ($needs as $declared) {
            foreach ($declared->features as $feature) {
                $counts[$feature->value] = ($counts[$feature->value] ?? 0) + 1;
            }

            if ($declared->supportPerson) {
                ++$supportPersons;
            }
        }

        $tallies = [];

        foreach (Feature::cases() as $feature) {
            if (isset($counts[$feature->value])) {
                $tallies[] = new NeedTally($feature, $counts[$feature->value], new Answer($feature, $info->offer($feature)));
            }
        }

        ksort($needs, \SORT_STRING);

        return new self($info->gaps(), $tallies, $supportPersons, $needs);
    }

    /**
     * @return list<NeedTally> the declared features that nothing in the information offers
     */
    public function unmet(): array
    {
        return array_values(array_filter($this->tallies, static fn (NeedTally $tally): bool => $tally->isUnmet()));
    }
}
