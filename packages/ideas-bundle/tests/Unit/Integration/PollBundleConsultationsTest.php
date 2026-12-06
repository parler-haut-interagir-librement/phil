<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Integration;

use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Integration\Poll\PollBundleConsultations;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
use Phil\Poll\BallotKind;
use Phil\Poll\CountingMethods;
use Phil\PollBundle\Application\DefaultPollPolicy;
use Phil\PollBundle\Application\Exception\PollRefused;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use Phil\PollBundle\Infrastructure\Memory\InMemoryPollRepository;
use Phil\PollBundle\Infrastructure\Memory\InMemoryVoteRepository;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PollBundleConsultations::class)]
final class PollBundleConsultationsTest extends TestCase
{
    public function testAConsultationFromOpeningToResult(): void
    {
        $world = new World();
        $polls = new Polls(new InMemoryPollRepository(), new InMemoryVoteRepository(), $world->clock, new DefaultPollPolicy(), CountingMethods::defaults());
        $consultations = new Consultations($world->box, new PollBundleConsultations($polls, 'member'), $world->clock, $world->events);
        $dark = $world->idea(title: 'A dark theme for the editor');
        $keys = $world->idea('bob', title: 'Keyboard shortcuts everywhere');
        $closesAt = $world->clock->now()->modify('+7 days');

        $consultation = $consultations->open('lead', 'product', 'Which first?', [$dark->id(), $keys->id()], ConsultationBallot::Single, $closesAt);
        $poll = $polls->get($consultation->pollId());

        self::assertSame('Which first?', $poll->question());
        self::assertEquals([PollOption::of($dark->id(), 'A dark theme for the editor'), PollOption::of($keys->id(), 'Keyboard shortcuts everywhere')], $poll->options());
        self::assertSame(BallotKind::Single, $poll->rules()->kind);
        self::assertFalse($poll->isAnonymous());
        self::assertSame(ResultsVisibility::AfterClosing, $poll->resultsVisibility());
        self::assertEquals(ResourceReference::of('phil_ideas.consultation', $consultation->id()), $poll->subject());
        self::assertEquals(ResourceReference::of('member', 'lead'), $poll->createdBy());
        self::assertSame($closesAt->getTimestamp(), $poll->closesAt()?->getTimestamp());

        $polls->cast($poll->id, ResourceReference::of('member', 'cy'), [$keys->id()]);
        $polls->cast($poll->id, ResourceReference::of('member', 'dee'), [$keys->id()]);
        $polls->cast($poll->id, ResourceReference::of('member', 'eve'), [$dark->id()]);

        $closed = $consultations->close('mod', $consultation->id());

        self::assertSame([$keys->id()], $closed->result()?->winners());
        self::assertSame(3, $closed->result()->ballots);
        self::assertSame(['score' => 1, 'place' => 2], $closed->result()->standings[$dark->id()]);
        self::assertTrue($polls->get($poll->id)->isClosedAt($world->clock->now()));
        self::assertSame('mod', $closed->closedBy());
    }

    public function testTheKindsOfBallotAndADefaultMemberKind(): void
    {
        $world = new World();
        $polls = new Polls(new InMemoryPollRepository(), new InMemoryVoteRepository(), $world->clock, new DefaultPollPolicy(), CountingMethods::defaults());
        $adapter = new PollBundleConsultations($polls);
        $ideas = ['01JKA00000000000000000000A' => 'A dark theme for the editor', '01JKA00000000000000000000B' => 'Keyboard shortcuts'];

        $multiple = $polls->get($adapter->open('01JKC00000000000000000000A', 'mod', 'Which?', $ideas, ConsultationBallot::Multiple, null));
        $ranked = $polls->get($adapter->open('01JKC00000000000000000000B', 'mod', 'Which?', $ideas, ConsultationBallot::Ranked, null));

        self::assertSame(BallotKind::Multiple, $multiple->rules()->kind);
        self::assertSame(BallotKind::Ranked, $ranked->rules()->kind);
        self::assertNull($multiple->closesAt());
        self::assertEquals(ResourceReference::of('user', 'mod'), $multiple->createdBy());

        $polls->cast($ranked->id, ResourceReference::of('user', 'cy'), ['01JKA00000000000000000000B', '01JKA00000000000000000000A']);
        self::assertSame(['01JKA00000000000000000000B'], $adapter->close($ranked->id, 'mod')->winners());
        self::assertSame(['01JKA00000000000000000000B'], $adapter->close($ranked->id, 'mod')->winners());

        $this->expectException(PollRefused::class);
        $adapter->close($multiple->id, 'someone-else');
    }
}
