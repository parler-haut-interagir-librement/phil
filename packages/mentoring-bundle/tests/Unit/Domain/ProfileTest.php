<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(Profile::class)]
final class ProfileTest extends TestCase
{
    private function program(): Program
    {
        return Program::create('Program', new DateTimeImmutable('2026-11-01 08:00 UTC'));
    }

    public function testAMentorDeclaresTopicsLanguagesAndCapacity(): void
    {
        $program = $this->program();
        $now = new DateTimeImmutable('2026-11-01 12:00 UTC');
        $profile = Profile::declare($program, 'ada', Role::Mentor, [' PHP ', 'public-speaking', 'php', '42'], ['FR', 'en', 'fr'], 3, $now);

        self::assertTrue(Uuid::isValid($profile->id));
        self::assertSame($program, $profile->program());
        self::assertSame('ada', $profile->participant());
        self::assertSame(Role::Mentor, $profile->role());
        self::assertSame(['42', 'php', 'public-speaking'], $profile->topics());
        self::assertSame(['en', 'fr'], $profile->languages());
        self::assertSame(3, $profile->capacity());
        self::assertTrue($profile->isOpen());
        self::assertSame($now, $profile->createdAt());

        $profile->open(false);
        self::assertFalse($profile->isOpen());
        $profile->open(true);
        self::assertTrue($profile->isOpen());
    }

    public function testAMenteeHoldsOneMentorship(): void
    {
        $profile = Profile::declare($this->program(), 'grace', Role::Mentee, [], [], 7, new DateTimeImmutable());

        self::assertSame(1, $profile->capacity());
        self::assertSame([], $profile->topics());
        self::assertSame([], $profile->languages());

        $profile->redeclare(['go'], ['en'], 0);
        self::assertSame(1, $profile->capacity());
    }

    public function testRedeclaringReplacesTheCriteria(): void
    {
        $profile = Profile::declare($this->program(), 'ada', Role::Mentor, ['php'], ['en'], 2, new DateTimeImmutable());
        $profile->redeclare(['rust', 'go'], ['es'], 4);

        self::assertSame(['go', 'rust'], $profile->topics());
        self::assertSame(['es'], $profile->languages());
        self::assertSame(4, $profile->capacity());
    }

    public function testTheBoundsAreKept(): void
    {
        $topics = array_map(static fn (int $n): string => 't'.$n, range(1, 20));
        $languages = ['aa', 'ab', 'ae', 'af', 'ak', 'am', 'an', 'ar', 'as', 'eng'];
        $profile = Profile::declare($this->program(), 'ada', Role::Mentor, [...$topics, 't1'], $languages, 1, new DateTimeImmutable());

        self::assertCount(20, $profile->topics());
        self::assertCount(10, $profile->languages());

        $long = 'a'.str_repeat('-', 63);
        self::assertSame([$long], Profile::declare($this->program(), 'ada', Role::Mentor, [$long], [], 1, new DateTimeImmutable())->topics());
    }

    /**
     * @param list<string> $topics
     * @param list<string> $languages
     */
    #[DataProvider('refusals')]
    public function testOutOfBoundsValuesAreRefused(array $topics, array $languages, int $capacity, string $message): void
    {
        $this->expectExceptionObject(InvalidMentoring::because($message));
        Profile::declare($this->program(), 'ada', Role::Mentor, $topics, $languages, $capacity, new DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, int, string}>
     */
    public static function refusals(): iterable
    {
        $topic = 'A topic is a lowercase key of letters, digits and hyphens, at most 64 characters.';
        $language = 'A language is an ISO 639 code of two or three letters.';

        yield 'an empty topic' => [[''], [], 1, $topic];
        yield 'a topic starting with a hyphen' => [['-php'], [], 1, $topic];
        yield 'a topic with a space' => [['public speaking'], [], 1, $topic];
        yield 'a topic too long' => [['a'.str_repeat('b', 64)], [], 1, $topic];
        yield 'a topic on two lines' => [["php\nx"], [], 1, $topic];
        yield 'too many topics' => [array_map(static fn (int $n): string => 't'.$n, range(1, 21)), [], 1, 'A profile declares at most 20 topics.'];
        yield 'a language of one letter' => [[], ['e'], 1, $language];
        yield 'a language of four letters' => [[], ['engl'], 1, $language];
        yield 'a language with a region' => [[], ['en-ca'], 1, $language];
        yield 'too many languages' => [[], ['aa', 'ab', 'ae', 'af', 'ak', 'am', 'an', 'ar', 'as', 'av', 'ay'], 1, 'A profile declares at most 10 languages.'];
        yield 'a mentor without capacity' => [[], [], 0, 'A mentor holds at least one mentorship.'];
    }

    public function testRedeclaringChecksTheBounds(): void
    {
        $profile = Profile::declare($this->program(), 'ada', Role::Mentor, ['php'], ['en'], 2, new DateTimeImmutable());

        try {
            $profile->redeclare(['php'], ['en'], 0);
            self::fail('A mentor without capacity is refused.');
        } catch (InvalidMentoring) {
            self::assertSame(2, $profile->capacity());
        }

        $this->expectException(InvalidMentoring::class);
        $profile->redeclare(['PHP!'], [], 1);
    }

    public function testAParticipantThatIsAnAddressIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMentoring::because('A participant is a stable identifier, never an e-mail address.'));
        Profile::declare($this->program(), 'ada@example.org', Role::Mentee, [], [], 1, new DateTimeImmutable());
    }
}
