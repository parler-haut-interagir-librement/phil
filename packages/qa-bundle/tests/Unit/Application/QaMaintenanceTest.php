<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Application;

use Override;
use Phil\QaBundle\Application\ForgottenMember;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\QaMaintenance;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Event\AcceptanceReminderDue;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository;
use Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy;
use Phil\QaBundle\Infrastructure\Recognition\NoRecognitions;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\World;
use Phil\Ranking\Ranker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(QaMaintenance::class)]
#[CoversClass(ForgottenMember::class)]
final class QaMaintenanceTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testRefreshingTheKeysStillDecaying(): void
    {
        $old = $this->world->questions->ask('ana', 'course-1', 'An old question here', 'Body.');
        $this->world->clock->modify('+1 hour');
        $new = $this->world->questions->ask('bob', 'course-1', 'A new question here', 'Body.');
        $oldKey = $old->hotKey();
        $this->world->clock->modify('+1 day');

        self::assertSame(1, $this->world->maintenance->refreshKeys(1));
        self::assertLessThan($oldKey, $old->hotKey(), 'The oldest key computed is refreshed first.');
        self::assertSame('2026-12-03 11:00:00', $old->keyRefreshedAt()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-02 11:00:00', $new->keyRefreshedAt()->format('Y-m-d H:i:s'));

        self::assertSame(2, $this->world->maintenance->refreshKeys());
        self::assertSame('2026-12-03 11:00:00', $new->keyRefreshedAt()->format('Y-m-d H:i:s'));
    }

    public function testAKeyPastItsHorizonIsNoLongerRefreshed(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'An old question here', 'Body.');
        $this->world->clock->modify('+400 days');

        self::assertSame(1, $this->world->maintenance->refreshKeys());
        self::assertSame(0.0, $question->hotKey());
        self::assertSame(0, $this->world->maintenance->refreshKeys());
    }

    public function testTheBoundsOfABatch(): void
    {
        self::assertThrown(InvalidQa::class, 'A batch reads 1 to 1000 rows.', fn (): int => $this->world->maintenance->refreshKeys(0));
        self::assertThrown(InvalidQa::class, 'A batch reads', fn (): int => $this->world->maintenance->refreshKeys(1001));
        self::assertThrown(InvalidQa::class, 'A batch reads', fn (): array => $this->world->maintenance->remindAcceptance(0));
        self::assertSame(0, $this->world->maintenance->refreshKeys(1000));
        self::assertSame([], $this->world->maintenance->remindAcceptance(1000));
    }

    public function testRemindingOnceAfterTheDelay(): void
    {
        $answered = $this->world->questions->ask('ana', 'course-1', 'An answered question', 'Body.');
        $this->world->answers->answer($answered->id(), 'bob', 'Answer.');
        $unanswered = $this->world->questions->ask('ana', 'course-1', 'An unanswered question', 'Body.');
        $accepted = $this->world->questions->ask('ana', 'course-1', 'An accepted question', 'Body.');
        $this->world->answers->accept($this->world->answers->answer($accepted->id(), 'bob', 'Answer.')->id(), 'ana');
        $closed = $this->world->questions->ask('ana', 'course-1', 'A closed question here', 'Body.');
        $this->world->answers->answer($closed->id(), 'bob', 'Answer.');
        $this->world->questions->close($closed->id(), 'mod', CloseReason::OffTopic);
        $this->world->events->clear();

        $this->world->clock->modify('+7 days -1 second');
        self::assertSame([], $this->world->maintenance->remindAcceptance());

        $this->world->clock->modify('+1 second');
        self::assertSame([$answered->id()], $this->world->maintenance->remindAcceptance());
        self::assertSame('2026-12-09 10:00:00', $answered->remindedAt()?->format('Y-m-d H:i:s'));
        self::assertNotNull($this->world->repository->find($answered->id())?->remindedAt());
        self::assertEquals([new AcceptanceReminderDue($answered->id(), 'ana')], $this->world->events->all());
        self::assertNull($unanswered->remindedAt());

        $this->world->clock->modify('+30 days');
        self::assertSame([], $this->world->maintenance->remindAcceptance(), 'One reminder at most.');
    }

    public function testRemindersOldestFirstAndBounded(): void
    {
        $first = $this->world->questions->ask('ana', 'course-1', 'The first question', 'Body.');
        $this->world->answers->answer($first->id(), 'bob', 'Answer.');
        $this->world->clock->modify('+1 hour');

        $second = $this->world->questions->ask('ana', 'course-1', 'The second question', 'Body.');
        $this->world->answers->answer($second->id(), 'bob', 'Answer.');
        $this->world->clock->modify('+8 days');

        self::assertSame([$first->id()], $this->world->maintenance->remindAcceptance(1));
        self::assertSame([$second->id()], $this->world->maintenance->remindAcceptance());
    }

    public function testNoReminderWithoutADelay(): void
    {
        $world = new World(reminderDays: null);
        $question = $world->questions->ask('ana', 'course-1', 'An answered question', 'Body.');
        $world->answers->answer($question->id(), 'bob', 'Answer.');
        $world->clock->modify('+100 days');

        self::assertSame([], $world->maintenance->remindAcceptance());
        self::assertNull($question->remindedAt());
    }

    public function testTheDelayAndTheStandInAreChecked(): void
    {
        $posts = new Posts(new InMemoryQuestionRepository(), new OpenQaPolicy(), new NoRecognitions(), new Ranker());
        $clock = new MockClock();

        self::assertThrown(InvalidQa::class, 'A reminder comes 1 to 365 days after the question, or never.', static fn (): QaMaintenance => new QaMaintenance($posts, $clock, null, 0));
        self::assertThrown(InvalidQa::class, 'A reminder comes', static fn (): QaMaintenance => new QaMaintenance($posts, $clock, null, 366));
        self::assertThrown(InvalidQa::class, 'A member', static fn (): QaMaintenance => new QaMaintenance($posts, $clock, null, 1, 'a@b'));
        self::assertInstanceOf(QaMaintenance::class, new QaMaintenance($posts, $clock, null, 1));
        self::assertInstanceOf(QaMaintenance::class, new QaMaintenance($posts, $clock, null, 365));
    }

    public function testForgettingAMember(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $answer = $this->world->answers->answer($question->id(), 'bob', 'From the bottom.');
        $own = $this->world->questions->ask('bob', 'course-1', 'A question of the erased', 'Body.');
        $this->world->votes->vote($question->id(), 'bob');
        $this->world->votes->vote($answer->id(), 'cy');

        $other = $this->world->answers->answer($question->id(), 'cy', 'Another.');
        $this->world->votes->vote($other->id(), 'bob');
        $this->world->answers->accept($other->id(), 'ana');
        $this->world->questions->close($own->id(), 'mod', CloseReason::OffTopic);
        $this->world->recognitions->clear();

        $forgotten = $this->world->maintenance->forgetMember('bob');

        self::assertEquals(new ForgottenMember(2, 2), $forgotten);
        self::assertSame(0, $question->upvotes());
        self::assertSame(0, $other->upvotes());
        self::assertSame(1, $answer->upvotes(), 'The votes for the erased member stay.');
        self::assertSame('ghost', $answer->author());
        self::assertSame('ghost', $own->author());
        self::assertSame('ana', $question->author());
        self::assertEqualsCanonicalizing([
            '-question_upvoted bob>ana qa:question:'.$question->id(),
            '-answer_upvoted bob>cy qa:answer:'.$other->id(),
        ], $this->world->recognitions->log);
        self::assertSame([], $this->world->repository->votesBy('bob', 10));
    }

    public function testForgettingTheModeratorWhoClosedAndAccepted(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $answer = $this->world->answers->answer($question->id(), 'bob', 'From the bottom.');
        $this->world->answers->accept($answer->id(), 'mod');
        $this->world->questions->close($question->id(), 'mod', CloseReason::OffTopic);

        self::assertEquals(new ForgottenMember(0, 0), $this->world->maintenance->forgetMember('mod'));
        self::assertSame('ghost', $question->acceptedBy());
        self::assertSame('ghost', $question->closedBy());
    }

    public function testForgettingVotesOnPostsGone(): void
    {
        $question = $this->world->questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $answer = $this->world->answers->answer($question->id(), 'bob', 'From the bottom.');
        $this->world->votes->vote($answer->id(), 'cy');
        $this->world->votes->vote($question->id(), 'cy');

        $vote = $this->world->repository->vote($answer->id(), 'cy');
        self::assertNotNull($vote);
        $this->world->repository->removeAnswer($answer);
        $this->world->repository->saveVote($vote);
        $this->world->recognitions->clear();

        self::assertSame(2, $this->world->maintenance->forgetMember('cy')->votesRemoved);
        self::assertSame(['-question_upvoted cy>ana qa:question:'.$question->id()], $this->world->recognitions->log);

        $this->world->votes->vote($question->id(), 'dee');
        $dee = $this->world->repository->vote($question->id(), 'dee');
        self::assertNotNull($dee);
        $this->world->repository->remove($question);
        $this->world->repository->saveVote($dee);
        $this->world->recognitions->clear();

        self::assertSame(1, $this->world->maintenance->forgetMember('dee')->votesRemoved);
        self::assertSame([], $this->world->recognitions->log);
    }

    public function testForgettingManyVotes(): void
    {
        for ($i = 0; $i < Posts::VOTE_BATCH + 2; ++$i) {
            $question = $this->world->questions->ask('ana', 'course-1', 'Question number '.$i, 'Body.');
            $this->world->votes->vote($question->id(), 'cy');
        }

        self::assertSame(Posts::VOTE_BATCH + 2, $this->world->maintenance->forgetMember('cy')->votesRemoved);
    }
}
