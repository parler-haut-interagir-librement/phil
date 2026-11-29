<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\MentoringBundle\Application\Matcher;
use Phil\MentoringBundle\Application\Suggestion;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Matcher::class)]
#[CoversClass(Suggestion::class)]
final class MatcherTest extends TestCase
{
    private Program $program;

    protected function setUp(): void
    {
        $this->program = Program::create('Program', new DateTimeImmutable('2026-11-01 08:00 UTC'));
    }

    /**
     * @param list<string> $topics
     * @param list<string> $languages
     */
    private function profile(string $participant, Role $role, array $topics = [], array $languages = [], int $capacity = 3): Profile
    {
        return Profile::declare($this->program, $participant, $role, $topics, $languages, $capacity, new DateTimeImmutable('2026-11-01 09:00 UTC'));
    }

    /**
     * @param list<Suggestion> $suggestions
     *
     * @return list<string>
     */
    private function names(array $suggestions): array
    {
        return array_map(static fn (Suggestion $suggestion): string => $suggestion->mentor->participant(), $suggestions);
    }

    public function testTheMentorsWhoShareTheMostTopicsComeFirstThenTheLeastLoaded(): void
    {
        $mentee = $this->profile('grace', Role::Mentee, ['go', 'php', 'talks'], ['en', 'fr']);
        $mentors = [
            $this->profile('zoe', Role::Mentor, ['php'], ['en']),
            $this->profile('bob', Role::Mentor, ['php', 'talks'], ['fr']),
            $this->profile('amy', Role::Mentor, ['php'], ['de', 'fr']),
            $this->profile('cid', Role::Mentor, ['php', 'go', 'talks'], []),
            $this->profile('dan', Role::Mentor, ['php'], ['en']),
        ];

        $suggestions = new Matcher()->rank($mentee, $mentors, ['amy' => 2, 'zoe' => 1, 'dan' => 1], [], 10);

        self::assertSame(['cid', 'bob', 'dan', 'zoe', 'amy'], $this->names($suggestions));
        self::assertSame(['go', 'php', 'talks'], $suggestions[0]->sharedTopics);
        self::assertSame([], $suggestions[0]->sharedLanguages);
        self::assertSame(['php', 'talks'], $suggestions[1]->sharedTopics);
        self::assertSame(['fr'], $suggestions[1]->sharedLanguages);
        self::assertSame(['fr'], $suggestions[4]->sharedLanguages);
        self::assertSame([0, 0, 1, 1, 2], array_map(static fn (Suggestion $suggestion): int => $suggestion->load, $suggestions));
        self::assertSame([3, 3, 2, 2, 1], array_map(static fn (Suggestion $suggestion): int => $suggestion->freePlaces(), $suggestions));
    }

    public function testTheLimit(): void
    {
        $mentee = $this->profile('grace', Role::Mentee);
        $mentors = [$this->profile('b', Role::Mentor), $this->profile('a', Role::Mentor), $this->profile('c', Role::Mentor)];

        self::assertSame(['a', 'b'], $this->names(new Matcher()->rank($mentee, $mentors, [], [], 2)));
        self::assertSame([], new Matcher()->rank($mentee, $mentors, [], [], 0));
        self::assertSame([], new Matcher()->rank($mentee, $mentors, [], [], -1));
    }

    public function testAMentorIsLeftOut(): void
    {
        $mentee = $this->profile('grace', Role::Mentee, ['php'], ['fr']);
        $closed = $this->profile('closed', Role::Mentor, ['php'], ['fr']);
        $closed->open(false);

        $mentors = [
            $this->profile('fits', Role::Mentor, ['php'], ['fr']),
            $closed,
            $this->profile('full', Role::Mentor, ['php'], ['fr'], 2),
            $this->profile('grace', Role::Mentor, ['php'], ['fr']),
            $this->profile('mentee', Role::Mentee, ['php'], ['fr']),
            $this->profile('english', Role::Mentor, ['php'], ['en']),
            $this->profile('rust', Role::Mentor, ['rust'], ['fr']),
            $this->profile('nothing', Role::Mentor, [], ['fr']),
            $this->profile('excluded', Role::Mentor, ['php'], ['fr']),
            $this->profile('almost', Role::Mentor, ['php'], ['fr'], 2),
        ];

        self::assertSame(['fits', 'almost'], $this->names(new Matcher()->rank($mentee, $mentors, ['full' => 2, 'almost' => 1], ['excluded'], 10)));
    }

    public function testCriteriaLeftEmptyMatchAnyone(): void
    {
        $mentee = $this->profile('grace', Role::Mentee);
        $mentors = [$this->profile('b', Role::Mentor, ['php'], ['en']), $this->profile('a', Role::Mentor)];

        $suggestions = new Matcher()->rank($mentee, $mentors, [], [], 10);
        self::assertSame(['a', 'b'], $this->names($suggestions));
        self::assertSame([[], []], [$suggestions[1]->sharedTopics, $suggestions[1]->sharedLanguages]);

        $speaks = $this->profile('linus', Role::Mentee, [], ['fi']);
        self::assertSame(['a'], $this->names(new Matcher()->rank($speaks, $mentors, [], [], 10)));
    }
}
