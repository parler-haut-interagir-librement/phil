<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Application;

use Phil\MentoringBundle\Domain\Model\Profile;

/**
 * A mentor suggested to a mentee, with what they share: the reasons are shown, never a hidden score.
 */
final readonly class Suggestion
{
    /**
     * @param list<string> $sharedTopics    the topics the mentee seeks and the mentor brings
     * @param list<string> $sharedLanguages the languages both speak
     * @param int          $load            the mentorships the mentor holds now
     */
    public function __construct(
        public Profile $mentor,
        public array $sharedTopics,
        public array $sharedLanguages,
        public int $load,
    ) {
    }

    /**
     * The places the mentor has left.
     */
    public function freePlaces(): int
    {
        return $this->mentor->capacity() - $this->load;
    }
}
