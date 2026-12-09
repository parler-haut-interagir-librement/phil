<?php

declare(strict_types=1);

namespace Phil\LegalNotices;

use Override;
use Phil\LegalNotices\Contract\RetentionDurations;
use Phil\LegalNotices\Exception\InvalidLegalNotice;

/**
 * The retention periods of several sources, such as the schedule of the site then its backups, listed source after
 * source. Two periods of the same identifier are refused: the body would not know which one `${retention.<id>}` names.
 */
final readonly class ChainedRetentionDurations implements RetentionDurations
{
    /**
     * @param iterable<RetentionDurations> $sources
     */
    public function __construct(
        private iterable $sources,
    ) {
    }

    /**
     * @throws InvalidLegalNotice when two sources list the same identifier
     */
    #[Override]
    public function durations(): array
    {
        $durations = [];
        $ids = [];

        foreach ($this->sources as $source) {
            foreach ($source->durations() as $duration) {
                if (\in_array($duration->id, $ids, true)) {
                    throw InvalidLegalNotice::because('duplicate_retention', \sprintf('Two retention periods are named "%s".', $duration->id));
                }

                $ids[] = $duration->id;
                $durations[] = $duration;
            }
        }

        return $durations;
    }
}
