<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\MentoringBundle\Application\Exception\MentoringRefused;
use Phil\MentoringBundle\Application\Mentoring;
use Phil\MentoringBundle\Application\Suggestion;
use Phil\MentoringBundle\Domain\Event\MentorshipCompleted;
use Phil\MentoringBundle\Domain\Event\MentorshipProposed;
use Phil\MentoringBundle\Domain\Event\MentorshipStarted;
use Phil\MentoringBundle\Domain\Event\SharedNoteAdded;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use Phil\MentoringBundle\Domain\Status\RefusalReason;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Phil\MentoringBundle\PhilMentoringBundle;
use Phil\MentoringBundle\Tests\Functional\App\RecordedEvents;
use Phil\MentoringBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A mentorship from the profiles to its completion, through the container, on SQLite.
 */
#[CoversClass(PhilMentoringBundle::class)]
final class MentoringBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $id, string $class): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    public function testAMentorshipFromTheProfilesToItsCompletion(): void
    {
        $mentoring = $this->service(Mentoring::class, Mentoring::class);
        $program = $mentoring->createProgram('Cohort 2027');

        try {
            $mentoring->declare($program->id, 'ada', Role::Mentor, ['php'], ['en'], 3);
            self::fail('The configured maximum is two.');
        } catch (InvalidMentoring $invalidMentoring) {
            self::assertSame('A mentor holds at most 2 mentorships.', $invalidMentoring->getMessage());
        }

        $mentoring->declare($program->id, 'ada', Role::Mentor, ['php', 'talks'], ['en', 'fr'], 1);
        $mentoring->declare($program->id, 'bob', Role::Mentor, ['php'], ['fr'], 2);
        $mentoring->declare($program->id, 'grace', Role::Mentee, ['talks', 'php'], ['fr']);
        $mentoring->declare($program->id, 'linus', Role::Mentee, ['php'], ['fr']);

        $suggestions = $mentoring->suggest($program->id, 'grace');
        self::assertSame(['ada', 'bob'], array_map(static fn (Suggestion $suggestion): string => $suggestion->mentor->participant(), $suggestions));
        self::assertSame(['php', 'talks'], $suggestions[0]->sharedTopics);

        $mentorship = $mentoring->propose($program->id, 'ada', 'grace', 'grace');
        $mentoring->accept($mentorship->id, 'ada');

        try {
            $mentoring->propose($program->id, 'ada', 'linus');
            self::fail('ada is full.');
        } catch (MentoringRefused $mentoringRefused) {
            self::assertSame(RefusalReason::MentorFull, $mentoringRefused->reason);
        }

        $mentoring->agree($mentorship->id, 'grace', ['Give a lightning talk'], 14);
        $mentoring->recordMeeting($mentorship->id, 'ada', new DateTimeImmutable('-2 hours'), new DateTimeImmutable('-1 hour'));
        $mentoring->addNote($mentorship->id, 'ada', 'Outline by Friday.', Visibility::Shared);
        $mentoring->addNote($mentorship->id, 'grace', 'Practise in front of a mirror.');
        $mentoring->reachGoal($mentorship->id, 'grace', 0);

        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $entityManager->clear();

        self::assertSame(['Outline by Friday.'], array_map(static fn (Note $note): string => $note->body(), $mentoring->notes($mentorship->id, 'ada')));
        self::assertCount(2, $mentoring->notes($mentorship->id, 'grace'));
        self::assertCount(1, $mentoring->meetings($mentorship->id, 'grace'));
        self::assertNotNull($mentoring->nextMeetingDue($mentorship->id));
        self::assertNotNull($mentoring->mentorship($mentorship->id)->goals()[0]['reached_at']);

        $completed = $mentoring->complete($mentorship->id, 'grace');
        self::assertSame(MentorshipStatus::Completed, $completed->status());
        $next = $mentoring->propose($program->id, 'ada', 'linus');
        self::assertNotSame($completed->id, $next->id, 'the place freed takes a new proposal');
        self::assertSame(MentorshipStatus::Proposed, $next->status());

        $heard = array_map(static fn (object $event): string => $event::class, $this->service(RecordedEvents::class, RecordedEvents::class)->events);
        self::assertSame([MentorshipProposed::class, MentorshipStarted::class, SharedNoteAdded::class, MentorshipCompleted::class, MentorshipProposed::class], $heard);
    }
}
