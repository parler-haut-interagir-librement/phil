<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\MentoringBundle\Application\Mentoring;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Phil\MentoringBundle\Infrastructure\Privacy\MentoringPrivacy;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryMeetings;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryMentorships;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryNotes;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryProfiles;
use Phil\MentoringBundle\Tests\Unit\Fixture\InMemoryPrograms;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(MentoringPrivacy::class)]
#[CoversClass(Mentoring::class)]
final class MentoringPrivacyTest extends TestCase
{
    private InMemoryNotes $notes;

    private MockClock $clock;

    private Mentoring $mentoring;

    protected function setUp(): void
    {
        $this->notes = new InMemoryNotes();
        $this->clock = new MockClock('2026-11-01 12:00:00 UTC');
        $this->mentoring = new Mentoring(new InMemoryPrograms(), new InMemoryProfiles(), new InMemoryMentorships(), new InMemoryMeetings(), $this->notes, $this->clock);
    }

    private function active(): Mentorship
    {
        $program = $this->mentoring->createProgram('Welcome');
        $this->mentoring->declare($program->id, 'ada', Role::Mentor, ['php'], ['en'], 2);
        $this->mentoring->declare($program->id, 'grace', Role::Mentee, ['php'], ['en']);

        $mentorship = $this->mentoring->propose($program->id, 'ada', 'grace', 'ada');
        $this->clock->sleep(60);

        return $this->mentoring->accept($mentorship->id, 'grace');
    }

    public function testAParticipantIsExportedWithoutTheOtherPersonThenErasedAndTheReportStaysTheSame(): void
    {
        $mentorship = $this->active();
        $this->mentoring->agree($mentorship->id, 'ada', ['Ship a package']);
        $this->mentoring->addNote($mentorship->id, 'ada', 'Shy at first.');
        $this->mentoring->addNote($mentorship->id, 'grace', 'Asks a lot.', Visibility::Shared);

        $this->clock->sleep(60);
        $this->mentoring->complete($mentorship->id, 'ada');

        $privacy = new MentoringPrivacy($this->mentoring);
        $ada = DataSubject::fromString('ada');
        $record = [
            'program' => 'Welcome',
            'role' => 'mentor',
            'status' => 'completed',
            'goals' => [['title' => 'Ship a package', 'reached_at' => null]],
            'proposed_at' => '2026-11-01T12:00:00+00:00',
            'started_at' => '2026-11-01T12:01:00+00:00',
            'ended_at' => '2026-11-01T12:02:00+00:00',
        ];

        self::assertSame('mentoring', $privacy->module()->value);
        self::assertSame([
            'profiles' => [['program' => 'Welcome', 'role' => 'mentor', 'topics' => ['php'], 'languages' => ['en'], 'capacity' => 2, 'open' => true, 'created_at' => '2026-11-01T12:00:00+00:00']],
            'mentorships' => [$record],
            'notes' => [['body' => 'Shy at first.', 'visibility' => 'private', 'created_at' => '2026-11-01T12:01:00+00:00']],
        ], $privacy->export($ada));

        $report = $privacy->erase($ada);

        self::assertSame([
            'phil_mentoring_profile' => ErasureEffect::Deleted,
            'phil_mentoring_note' => ErasureEffect::Deleted,
            'phil_mentoring_mentorship' => ErasureEffect::Survives,
        ], $report->effects);
        self::assertSame(['mentorships' => [$record]], $privacy->export($ada));
        self::assertSame('mentee', $this->mentoring->export('grace')['mentorships'][0]['role']);
        self::assertCount(1, $this->notes->notes);
        self::assertEquals($report, $privacy->erase($ada));
    }

    public function testAProposalIsExportedWithoutAStart(): void
    {
        $program = $this->mentoring->createProgram('Welcome');
        $this->mentoring->declare($program->id, 'ada', Role::Mentor, [], [], 2);
        $this->mentoring->declare($program->id, 'grace', Role::Mentee, [], []);
        $this->mentoring->propose($program->id, 'ada', 'grace', 'ada');

        $mentorship = $this->mentoring->export('ada')['mentorships'][0];

        self::assertSame(['proposed', null, null], [$mentorship['status'], $mentorship['started_at'], $mentorship['ended_at']]);
    }

    public function testEveryNoteIsExported(): void
    {
        $mentorship = $this->active();

        for ($i = 0; $i <= Mentoring::EXPORT_PAGE; ++$i) {
            $this->mentoring->addNote($mentorship->id, 'ada', 'Note '.$i);
        }

        self::assertCount(Mentoring::EXPORT_PAGE + 1, $this->mentoring->export('ada')['notes']);
    }

    public function testSomeoneWithoutAPartHasNothingHere(): void
    {
        self::assertSame([], new MentoringPrivacy($this->mentoring)->export(DataSubject::fromString('ada@example.org')));
    }
}
