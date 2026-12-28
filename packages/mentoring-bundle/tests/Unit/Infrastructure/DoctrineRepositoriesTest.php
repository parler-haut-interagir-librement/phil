<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMentorshipRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineNoteRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineProgramRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The programs, profiles, mentorships, meetings and notes on SQLite in memory, their tables created from the mapping,
 * each read with the entity manager cleared, and the widths and the nullability of the columns read from the metadata.
 */
#[CoversClass(DoctrineProgramRepository::class)]
#[CoversClass(DoctrineProfileRepository::class)]
#[CoversClass(DoctrineMentorshipRepository::class)]
#[CoversClass(DoctrineMeetingRepository::class)]
#[CoversClass(DoctrineNoteRepository::class)]
#[CoversClass(Program::class)]
#[CoversClass(Profile::class)]
#[CoversClass(Mentorship::class)]
#[CoversClass(Meeting::class)]
#[CoversClass(Note::class)]
final class DoctrineRepositoriesTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineProgramRepository $programs;

    private DoctrineProfileRepository $profiles;

    private DoctrineMentorshipRepository $mentorships;

    private DoctrineMeetingRepository $meetings;

    private DoctrineNoteRepository $notes;

    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('PRAGMA foreign_keys = ON');

        $this->entityManager = new EntityManager($connection, $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->programs = new DoctrineProgramRepository($this->entityManager);
        $this->profiles = new DoctrineProfileRepository($this->entityManager);
        $this->mentorships = new DoctrineMentorshipRepository($this->entityManager);
        $this->meetings = new DoctrineMeetingRepository($this->entityManager);
        $this->notes = new DoctrineNoteRepository($this->entityManager);
    }

    /**
     * @param list<string> $parameters
     */
    private function number(string $sql, array $parameters = []): int
    {
        $value = $this->entityManager->getConnection()->fetchOne($sql, $parameters);
        self::assertIsNumeric($value);

        return (int) $value;
    }

    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }

    private function program(string $title = 'Program'): Program
    {
        $program = Program::create($title, $this->at('2026-11-01 08:00'));
        $this->programs->save($program);

        return $program;
    }

    /**
     * @param list<string> $topics
     */
    private function profile(Program $program, string $participant, Role $role = Role::Mentor, array $topics = [], string $at = '2026-11-01 09:00'): Profile
    {
        $profile = Profile::declare($program, $participant, $role, $topics, ['en'], 3, $this->at($at));
        $this->profiles->save($profile);

        return $profile;
    }

    private function mentorship(Program $program, string $mentor, string $mentee, string $at = '2026-11-01 12:00'): Mentorship
    {
        $mentorship = Mentorship::propose($program, $mentor, $mentee, $this->at($at));
        $this->mentorships->save($mentorship);

        return $mentorship;
    }

    /**
     * @param list<object> $items
     *
     * @return list<string>
     */
    private function ids(array $items): array
    {
        return array_map(static fn (object $item): string => property_exists($item, 'id') && \is_string($item->id) ? $item->id : '', $items);
    }

    public function testAProgramIsKeptAndRemovedWithEverythingInIt(): void
    {
        $program = $this->program('Women in tech');
        $this->entityManager->clear();

        $read = $this->programs->get($program->id);
        self::assertNotNull($read);
        self::assertNotSame($program, $read);
        self::assertSame(['Women in tech', '2026-11-01T13:00:00+00:00'], [$read->title(), $read->createdAt()->format(\DATE_ATOM)]);
        self::assertNull($this->programs->get('nope'));

        $profile = $this->profile($read, 'ada');
        $mentorship = $this->mentorship($read, 'ada', 'grace');
        $mentorship->accept('ada', $this->at('2026-11-02 09:00'));
        $mentorship->accept('grace', $this->at('2026-11-02 09:00'));

        $this->mentorships->save($mentorship);
        $meeting = Meeting::held($mentorship, $this->at('2026-11-03 09:00'), $this->at('2026-11-03 10:00'), $this->at('2026-11-04 09:00'));
        $this->meetings->save($meeting);
        $note = Note::write($mentorship, 'ada', Visibility::Shared, 'Hello', $this->at('2026-11-03 11:00'));
        $this->notes->save($note);

        $this->programs->remove($read);
        $this->entityManager->clear();

        self::assertNull($this->programs->get($program->id));
        self::assertNull($this->profiles->get($profile->id));
        self::assertNull($this->mentorships->get($mentorship->id));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM '.Meeting::TABLE));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM '.Note::TABLE));
    }

    public function testProfilesAreKeptFoundAndListed(): void
    {
        $program = $this->program();
        $other = $this->program('Other');
        $ada = $this->profile($program, 'ada', Role::Mentor, ['php', 'go'], '2026-11-01 10:00');
        $bob = $this->profile($program, 'bob', Role::Mentor, [], '2026-11-01 09:00');
        $closed = $this->profile($program, 'cid');
        $closed->open(false);

        $this->profiles->save($closed);
        $this->profile($program, 'grace', Role::Mentee);
        $this->profile($other, 'dan');
        $adaMentee = $this->profile($program, 'ada', Role::Mentee);
        $adaElsewhere = $this->profile($other, 'ada');
        $this->entityManager->clear();

        $read = $this->profiles->get($ada->id);
        self::assertNotNull($read);
        self::assertSame(['ada', Role::Mentor, ['go', 'php'], ['en'], 3, true, '2026-11-01T15:00:00+00:00', $program->id], [$read->participant(), $read->role(), $read->topics(), $read->languages(), $read->capacity(), $read->isOpen(), $read->createdAt()->format(\DATE_ATOM), $read->program()->id]);
        self::assertNull($this->profiles->get('nope'));

        $program = $this->programs->get($program->id);
        self::assertNotNull($program);
        self::assertSame($ada->id, $this->profiles->find($program, 'ada', Role::Mentor)?->id);
        self::assertSame($adaMentee->id, $this->profiles->find($program, 'ada', Role::Mentee)?->id);
        self::assertNull($this->profiles->find($program, 'grace', Role::Mentor));
        self::assertNull($this->profiles->find($program, 'dan', Role::Mentor));

        self::assertSame([$bob->id, $ada->id], $this->ids($this->profiles->openMentors($program, 10)));
        self::assertSame([$bob->id], $this->ids($this->profiles->openMentors($program, 1)));

        $ids = [$ada->id, $adaMentee->id, $adaElsewhere->id];
        sort($ids);
        self::assertSame($ids, $this->ids($this->profiles->ofParticipant('ada')));
        self::assertSame([], $this->profiles->ofParticipant('nobody'));

        $read->open(false);
        $this->profiles->save($read);
        $this->entityManager->clear();
        self::assertFalse($this->profiles->get($ada->id)?->isOpen());

        $toRemove = $this->profiles->get($bob->id);
        self::assertNotNull($toRemove);
        $this->profiles->remove($toRemove);
        $this->entityManager->clear();
        self::assertNull($this->profiles->get($bob->id));
    }

    public function testTheLockCommitsRollsBackAndReadsTheProfileAgain(): void
    {
        $program = $this->program();
        $profile = $this->profile($program, 'ada');
        $connection = $this->entityManager->getConnection();

        $connection->executeStatement('UPDATE '.Profile::TABLE.' SET capacity = 5 WHERE id = ?', [$profile->id]);
        self::assertSame(3, $profile->capacity());

        $result = $this->profiles->exclusively($profile, static function () use ($profile, $connection): string {
            self::assertTrue($connection->isTransactionActive());
            self::assertSame(5, $profile->capacity(), 'the profile is read again');

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertFalse($connection->isTransactionActive());
        self::assertSame(1, $this->number('SELECT claims FROM '.Profile::TABLE.' WHERE id = ?', [$profile->id]));

        try {
            $this->profiles->exclusively($profile, function () use ($program): never {
                $this->mentorship($program, 'ada', 'grace');

                throw new RuntimeException('refused');
            });
        } catch (RuntimeException $runtimeException) {
            self::assertSame('refused', $runtimeException->getMessage(), 'the exception goes through');
        }

        self::assertFalse($connection->isTransactionActive());
        self::assertTrue($this->entityManager->isOpen());
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM '.Mentorship::TABLE), 'the work is rolled back');
        self::assertSame(1, $this->number('SELECT claims FROM '.Profile::TABLE.' WHERE id = ?', [$profile->id]));

        $mentee = $this->profile($program, 'grace', Role::Mentee);
        $this->profiles->exclusively($mentee, fn (): mixed => $this->profiles->exclusively($profile, fn (): Mentorship => $this->mentorship($program, 'ada', 'grace')));
        self::assertFalse($connection->isTransactionActive());
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM '.Mentorship::TABLE), 'the nested work is committed');
    }

    public function testMentorshipsAreKeptAndQueried(): void
    {
        $program = $this->program();
        $other = $this->program('Other');
        $first = $this->mentorship($program, 'ada', 'grace', '2026-11-01 12:00');
        $second = $this->mentorship($program, 'ada', 'linus', '2026-11-02 12:00');
        $declined = $this->mentorship($program, 'ada', 'margaret', '2026-11-03 12:00');
        $declined->decline($this->at('2026-11-04 12:00'));

        $this->mentorships->save($declined);
        $active = $this->mentorship($program, 'bob', 'dan', '2026-11-04 12:00');
        $active->accept('bob', $this->at('2026-11-05 09:00'));
        $active->accept('dan', $this->at('2026-11-05 10:00'));
        $active->agree(['Speak'], 14, $this->at('2027-01-01 00:00'), $this->at('2026-11-05 10:00'));
        $active->reach(0, $this->at('2026-11-06 10:00'));

        $this->mentorships->save($active);
        $elsewhere = $this->mentorship($other, 'ada', 'grace', '2026-11-05 12:00');
        $this->entityManager->clear();

        $read = $this->mentorships->get($active->id);
        self::assertNotNull($read);
        self::assertSame(
            ['bob', 'dan', MentorshipStatus::Active, [['title' => 'Speak', 'reached_at' => '2026-11-06T15:00:00+00:00']], 14, '2027-01-01T05:00:00+00:00', '2026-11-04T17:00:00+00:00', '2026-11-05T15:00:00+00:00', null, true, true],
            [$read->mentor(), $read->mentee(), $read->status(), $read->goals(), $read->frequencyDays(), $read->endsOn()?->format(\DATE_ATOM), $read->proposedAt()->format(\DATE_ATOM), $read->startedAt()?->format(\DATE_ATOM), $read->endedAt(), $read->acceptedBy('bob'), $read->acceptedBy('dan')],
        );
        self::assertSame('2026-11-04T17:00:00+00:00', $this->mentorships->get($declined->id)?->endedAt()?->format(\DATE_ATOM));
        self::assertNull($this->mentorships->get('nope'));

        $program = $this->programs->get($program->id);
        self::assertNotNull($program);
        self::assertSame($first->id, $this->mentorships->live($program, 'ada', 'grace')?->id);
        self::assertNull($this->mentorships->live($program, 'ada', 'margaret'), 'a declined mentorship is not live');
        self::assertNull($this->mentorships->live($program, 'grace', 'ada'));
        self::assertNull($this->mentorships->live($program, 'ada', 'dan'));
        self::assertSame($second->id, $this->mentorships->liveOfMentee($program, 'linus')?->id);
        self::assertSame($active->id, $this->mentorships->liveOfMentee($program, 'dan')?->id);
        self::assertNull($this->mentorships->liveOfMentee($program, 'margaret'));
        self::assertNull($this->mentorships->liveOfMentee($program, 'ada'));

        self::assertSame(['ada' => 2, 'bob' => 1], $this->mentorships->liveCounts($program, ['ada', 'bob', 'nobody']));
        self::assertSame(['bob' => 1], $this->mentorships->liveCounts($program, ['bob']));
        self::assertSame([], $this->mentorships->liveCounts($program, []));

        self::assertSame([$elsewhere->id, $declined->id, $second->id, $first->id], $this->ids($this->mentorships->ofParticipant('ada', 10)));
        self::assertSame([$elsewhere->id, $declined->id], $this->ids($this->mentorships->ofParticipant('ada', 2)));
        self::assertSame([$active->id], $this->ids($this->mentorships->ofParticipant('dan', 10)));
        self::assertSame([], $this->mentorships->ofParticipant('nobody', 10));

        $involving = [$elsewhere->id, $declined->id, $second->id, $first->id];
        sort($involving, \SORT_STRING);
        self::assertSame($involving, $this->ids($this->mentorships->involving('ada', 10)));
        self::assertSame(\array_slice($involving, 0, 2), $this->ids($this->mentorships->involving('ada', 2)));
        self::assertSame(\array_slice($involving, 2), $this->ids($this->mentorships->involving('ada', 10, $involving[1])));
        self::assertSame(array_values(array_diff($involving, [$declined->id])), $this->ids($this->mentorships->involving('ada', 10, live: true)));
        self::assertSame([$active->id], $this->ids($this->mentorships->involving('dan', 10)));
    }

    public function testMeetingsAreListedTheMostRecentFirst(): void
    {
        $program = $this->program();
        $mentorship = $this->mentorship($program, 'ada', 'grace');
        $other = $this->mentorship($program, 'bob', 'dan');
        $now = $this->at('2026-12-01 00:00');
        $early = Meeting::held($mentorship, $this->at('2026-11-03 09:00'), $this->at('2026-11-03 10:00'), $now);
        $late = Meeting::held($mentorship, $this->at('2026-11-10 09:00'), $this->at('2026-11-10 09:30'), $now);
        $middle = Meeting::held($mentorship, $this->at('2026-11-05 09:00'), $this->at('2026-11-05 11:00'), $now);

        foreach ([$early, $late, $middle, Meeting::held($other, $this->at('2026-11-20 09:00'), $this->at('2026-11-20 10:00'), $now)] as $meeting) {
            $this->meetings->save($meeting);
        }

        $this->entityManager->clear();
        $mentorship = $this->mentorships->get($mentorship->id);
        self::assertNotNull($mentorship);

        self::assertSame([$late->id, $middle->id, $early->id], $this->ids($this->meetings->ofMentorship($mentorship, 10)));
        self::assertSame([$late->id], $this->ids($this->meetings->ofMentorship($mentorship, 1)));

        $involving = [$early->id, $late->id, $middle->id];
        sort($involving, \SORT_STRING);
        self::assertSame($involving, $this->ids($this->meetings->involving('grace', 10)));
        self::assertSame([$involving[0]], $this->ids($this->meetings->involving('ada', 1)));
        self::assertSame(\array_slice($involving, 1), $this->ids($this->meetings->involving('ada', 10, $involving[0])));
        self::assertCount(1, $this->meetings->involving('dan', 10));

        $last = $this->meetings->last($mentorship);
        self::assertSame($late->id, $last?->id);
        self::assertSame(['2026-11-10T14:00:00+00:00', '2026-11-10T14:30:00+00:00', $mentorship->id], [$last->startsAt()->format(\DATE_ATOM), $last->endsAt()->format(\DATE_ATOM), $last->mentorship()->id]);

        $none = $this->mentorship($mentorship->program(), 'cid', 'eve');
        self::assertNull($this->meetings->last($none));
    }

    public function testNotesAreReadByTheirAuthorAndSharedOnesByBoth(): void
    {
        $program = $this->program();
        $mentorship = $this->mentorship($program, 'ada', 'grace');
        $other = $this->mentorship($program, 'bob', 'ada');
        $shared = Note::write($mentorship, 'ada', Visibility::Shared, 'Shared by ada', $this->at('2026-11-03 09:00'));
        $mine = Note::write($mentorship, 'ada', Visibility::Private, 'Private to ada', $this->at('2026-11-04 09:00'));
        $theirs = Note::write($mentorship, 'grace', Visibility::Private, 'Private to grace', $this->at('2026-11-05 09:00'));
        $answer = Note::write($mentorship, 'grace', Visibility::Shared, 'Shared by grace', $this->at('2026-11-06 09:00'));
        $elsewhere = Note::write($other, 'bob', Visibility::Shared, 'Elsewhere', $this->at('2026-11-07 09:00'));

        foreach ([$shared, $mine, $theirs, $answer, $elsewhere] as $note) {
            $this->notes->save($note);
        }

        $this->entityManager->clear();
        $mentorship = $this->mentorships->get($mentorship->id);
        self::assertNotNull($mentorship);

        self::assertSame([$answer->id, $mine->id, $shared->id], $this->ids($this->notes->readBy($mentorship, 'ada', 10)));
        self::assertSame([$answer->id, $theirs->id, $shared->id], $this->ids($this->notes->readBy($mentorship, 'grace', 10)));
        self::assertSame([$answer->id], $this->ids($this->notes->readBy($mentorship, 'grace', 1)));

        $read = $this->notes->readBy($mentorship, 'ada', 10)[1];
        self::assertSame(['ada', Visibility::Private, 'Private to ada', '2026-11-04T14:00:00+00:00'], [$read->author(), $read->visibility(), $read->body(), $read->createdAt()->format(\DATE_ATOM)]);

        $written = [$shared->id, $mine->id];
        sort($written, \SORT_STRING);
        self::assertSame($written, $this->ids($this->notes->writtenBy('ada', 10)));
        self::assertSame([$written[0]], $this->ids($this->notes->writtenBy('ada', 1)));
        self::assertSame([$written[1]], $this->ids($this->notes->writtenBy('ada', 10, $written[0])));

        self::assertSame(2, $this->notes->removeByAuthor('ada'));
        self::assertSame(0, $this->notes->removeByAuthor('nobody'));
        self::assertSame([$answer->id, $theirs->id], $this->ids($this->notes->readBy($mentorship, 'grace', 10)));
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM '.Note::TABLE.' WHERE author = ?', ['bob']));
    }

    public function testALiveLookupReadsOneRowEvenWhenTwoAreLive(): void
    {
        $program = $this->program();
        $this->mentorship($program, 'ada', 'grace', '2026-11-01 12:00');
        $this->mentorship($program, 'ada', 'grace', '2026-11-02 12:00');
        $this->entityManager->clear();
        $program = $this->programs->get($program->id);
        self::assertNotNull($program);

        self::assertInstanceOf(Mentorship::class, $this->mentorships->live($program, 'ada', 'grace'));
        self::assertInstanceOf(Mentorship::class, $this->mentorships->liveOfMentee($program, 'grace'));
    }

    public function testTheProfilesOfAParticipantAreListedByIdentifier(): void
    {
        $program = $this->program();
        $other = $this->program('Other');
        $first = $this->profile($program, 'ada');
        $second = $this->profile($other, 'ada');
        $this->entityManager->getConnection()->executeStatement('UPDATE '.Profile::TABLE.' SET id = ? WHERE id = ?', ['zzzzzzzz-zzzz-zzzz-zzzz-zzzzzzzzzzzz', $first->id]);
        $this->entityManager->clear();

        self::assertSame([$second->id, 'zzzzzzzz-zzzz-zzzz-zzzz-zzzzzzzzzzzz'], $this->ids($this->profiles->ofParticipant('ada')));
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function entities(): iterable
    {
        yield 'program' => [Program::class];
        yield 'profile' => [Profile::class];
        yield 'mentorship' => [Mentorship::class];
        yield 'meeting' => [Meeting::class];
        yield 'note' => [Note::class];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('entities')]
    public function testTheIdentifierIsAFixedUuidColumn(string $class): void
    {
        $mapping = $this->entityManager->getClassMetadata($class)->getFieldMapping('id');

        self::assertSame(36, $mapping->length);
        self::assertTrue($mapping->options['fixed'] ?? null);
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('parents')]
    public function testAnEntityCannotLoseItsParent(string $class, string $association): void
    {
        $mapping = $this->entityManager->getClassMetadata($class)->getAssociationMapping($association);
        self::assertInstanceOf(ToOneOwningSideMapping::class, $mapping);
        $columns = $mapping->joinColumns;

        self::assertCount(1, $columns);
        self::assertFalse($columns[0]->nullable);
        self::assertSame('CASCADE', $columns[0]->onDelete);
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function parents(): iterable
    {
        yield 'profile' => [Profile::class, 'program'];
        yield 'mentorship' => [Mentorship::class, 'program'];
        yield 'meeting' => [Meeting::class, 'mentorship'];
        yield 'note' => [Note::class, 'mentorship'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('enums')]
    public function testTheEnumColumnsHoldTheirLongestValue(string $class, string $field, int $length): void
    {
        self::assertSame($length, $this->entityManager->getClassMetadata($class)->getFieldMapping($field)->length);
    }

    /**
     * @return iterable<string, array{class-string, string, int}>
     */
    public static function enums(): iterable
    {
        yield 'role' => [Profile::class, 'role', 8];
        yield 'status' => [Mentorship::class, 'status', 16];
        yield 'visibility' => [Note::class, 'visibility', 8];
    }
}
