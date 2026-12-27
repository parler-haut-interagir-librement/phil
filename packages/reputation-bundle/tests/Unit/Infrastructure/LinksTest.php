<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use LogicException;
use Phil\ModerationBundle\Application\Contract\CurrentMember;
use Phil\ModerationBundle\Application\ModerationTargets;
use Phil\ModerationBundle\Application\Reasons;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Domain\Contract\ReportRepository;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\QaBundle\Integration\Reputation\ReputationRecognitions;
use Phil\Reputation\EntryType;
use Phil\Reputation\Event\ReputationChanged;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationChange;
use Phil\ReputationBundle\Application\HeldEvents;
use Phil\ReputationBundle\Infrastructure\EventListener\ForgetCachedStanding;
use Phil\ReputationBundle\Infrastructure\Moderation\ReportSerialVoting;
use Phil\ReputationBundle\Infrastructure\Qa\SerializedRecognitions;
use Phil\ReputationBundle\Infrastructure\TrustLevels\EvaluateTrustLevel;
use Phil\ReputationBundle\Infrastructure\TrustLevels\ReputationActivitySource;
use Phil\ReputationBundle\Tests\Unit\Fixture\Log;
use Phil\ReputationBundle\Tests\Unit\Fixture\WatchedTransaction;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The links to the other packages, where each fails or is missing; the functional suite follows them when all goes well.
 */
#[CoversClass(EvaluateTrustLevel::class)]
#[CoversClass(ReputationActivitySource::class)]
#[CoversClass(ReportSerialVoting::class)]
#[CoversClass(SerializedRecognitions::class)]
#[CoversClass(ForgetCachedStanding::class)]
final class LinksTest extends TestCase
{
    public function testTheMetricJoinsTheActivity(): void
    {
        $world = new World();
        $world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');

        $joined = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $inner = $this->createMock(ActivitySourceInterface::class);
        $inner->method('activityOf')->willReturnCallback(static fn (string $member): ?Activity => 'ada' === $member ? new Activity($joined, ['answers' => 3]) : null);
        $inner->expects(self::once())->method('members')->with('ada', 2)->willReturn(['bob']);

        self::assertEquals(new Activity($joined, ['answers' => 3, 'reputation' => 11]), new ReputationActivitySource($inner, $world->standings)->activityOf('ada'));
        self::assertEquals(new Activity($joined, ['answers' => 3, 'helped' => 11]), new ReputationActivitySource($inner, $world->standings, 'helped')->activityOf('ada'));
        self::assertNotInstanceOf(Activity::class, new ReputationActivitySource($inner, $world->standings)->activityOf('bob'));
        self::assertSame(['bob'], new ReputationActivitySource($inner, $world->standings)->members('ada', 2));
    }

    public function testAnEvaluationGoesByTheBus(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->with(new EvaluateMember('ada'))->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        new EvaluateTrustLevel($this->evaluations(), $bus)($this->changed('ada'));
    }

    public function testAnEvaluationThatFailsIsLogged(): void
    {
        $log = new Log();
        $failure = new LogicException('Down');
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException($failure);
        new EvaluateTrustLevel($this->evaluations(), $bus, $log)($this->changed('ada'));
        new EvaluateTrustLevel($this->evaluations(), $bus)($this->changed('ada'));

        self::assertSame([['error', 'The trust level of a member was not evaluated after a change of their reputation.', ['exception' => $failure]]], $log->lines);
    }

    public function testWithoutABusTheEvaluationRunsAtOnce(): void
    {
        $source = $this->createMock(ActivitySourceInterface::class);
        $source->expects(self::once())->method('activityOf')->with('ada')->willReturn(null);
        $log = new Log();
        new EvaluateTrustLevel($this->evaluations($source), null, $log)($this->changed('ada'));

        self::assertSame([], $log->lines);
    }

    public function testWithoutTheTrustLevelsNothingIsSent(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        new EvaluateTrustLevel(null, $bus)($this->changed('ada'));
    }

    public function testAReportIsWrittenInTheLanguageOfTheSiteAndItsFailureLogged(): void
    {
        $failure = new LogicException('Down');
        $repository = self::createStub(ReportRepository::class);
        $repository->method('add')->willThrowException($failure);
        $world = new World();
        $reports = new Reports($repository, new ModerationTargets([]), new ReflectionClass(Reasons::class)->newInstanceWithoutConstructor(), self::createStub(CurrentMember::class), $world->clock);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects(self::exactly(2))->method('trans')->with('moderation.serial_votes', ['%count%' => 5, '%day%' => '2026-12-26'], 'phil_reputation', 'fr')->willReturn('Votes en série');
        $log = new Log();
        $event = new SerialVotingDetected('bob', 'ada', '2026-12-26', 5);
        new ReportSerialVoting($reports, $translator, 'member', 'other', 'fr', $log)($event);
        new ReportSerialVoting($reports, $translator, 'member', 'other', 'fr')($event);

        self::assertSame([['error', 'Serial voting was not reported to the moderation.', ['exception' => $failure]]], $log->lines);
    }

    public function testTheRecognitionsOfTheQuestionsRunUnderTheLockAndTellAfterTheCommit(): void
    {
        $watched = new WatchedTransaction();
        $world = new World();
        $held = new HeldEvents($world->dispatcher);
        $qa = new SerializedRecognitions(new ReputationRecognitions(new Reputation($world->reputation->rules(), $world->store, $world->clock, $held)), $watched, $watched, $world->standings, $held);
        $world->dispatcher->listener = static function () use ($watched): void {
            $watched->steps[] = 'event';
        };
        self::assertSame(1, $world->standings->of('ada')->points);

        $qa->grant(RecognitionReason::AnswerAccepted, 'bob', 'ada', 'answer:1');
        self::assertSame(['lock ada', 'begin', 'commit', 'release', 'event'], $watched->steps);
        self::assertSame(16, $world->standings->of('ada')->points);

        $watched->steps = [];
        $qa->withdraw(RecognitionReason::AnswerAccepted, 'bob', 'ada', 'answer:1');
        self::assertSame(['lock ada', 'begin', 'commit', 'release', 'event'], $watched->steps);
        self::assertSame(1, $world->standings->of('ada')->points);
    }

    public function testAChangeOfTheLibraryItselfDropsTheStanding(): void
    {
        $world = new World();
        $world->standings->of('ada');
        $world->reputation->recognize('helpful', 'bob', 'ada', 'answer:1');
        new ForgetCachedStanding($world->standings)($this->changed('ada'));

        self::assertSame(11, $world->standings->of('ada')->points);
    }

    private function changed(string $member): ReputationChanged
    {
        return new ReputationChanged(new ReputationChange($member, 1, 11, EntryType::Recognition, new DateTimeImmutable('2026-12-26 12:00:00 UTC')));
    }

    private function evaluations(?ActivitySourceInterface $source = null): Evaluations
    {
        return new Evaluations(new ReflectionClass(TrustLevels::class)->newInstanceWithoutConstructor(), $source ?? self::createStub(ActivitySourceInterface::class));
    }
}
