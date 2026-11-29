<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Benchmark;

use DateTimeImmutable;
use Phil\MentoringBundle\Application\Matcher;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;

/**
 * What a suggestion pays at its bound: ranking the thousand open mentors the service reads at most, each with five of
 * twenty topics and two of six languages, a third of them holding mentorships, for a mentee who seeks three topics.
 */
final readonly class MatcherBench
{
    private Matcher $matcher;

    private Profile $mentee;

    /** @var list<Profile> */
    private array $mentors;

    /** @var array<string, int> */
    private array $loads;

    public function __construct()
    {
        $program = Program::create('Program', new DateTimeImmutable('2026-11-01 08:00 UTC'));
        $now = new DateTimeImmutable('2026-11-01 09:00 UTC');
        $topics = array_map(static fn (int $n): string => 'topic-'.$n, range(0, 19));
        $languages = ['en', 'fr', 'es', 'de', 'pt', 'it'];
        $mentors = [];
        $loads = [];

        for ($index = 0; $index < 1_000; ++$index) {
            $participant = 'mentor-'.$index;
            $mentors[] = Profile::declare($program, $participant, Role::Mentor, array_map(static fn (int $offset): string => $topics[($index + $offset * 3) % 20], range(0, 4)), [$languages[$index % 6], $languages[($index + 1) % 6]], 3, $now);

            if (0 === $index % 3) {
                $loads[$participant] = $index % 4;
            }
        }

        $this->matcher = new Matcher();
        $this->mentee = Profile::declare($program, 'mentee', Role::Mentee, ['topic-1', 'topic-4', 'topic-7'], ['fr'], 1, $now);
        $this->mentors = $mentors;
        $this->loads = $loads;
    }

    public function benchRankAThousandMentors(): void
    {
        $this->matcher->rank($this->mentee, $this->mentors, $this->loads, [], 10);
    }
}
