<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure\Moderation;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\ModerationBundle\Application\ModerationTargets;
use Phil\ModerationBundle\Application\NoCurrentMember;
use Phil\ModerationBundle\Application\Reasons;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\ModerationBundle\Infrastructure\Doctrine\DbalReportRepository;
use Phil\ModerationBundle\Infrastructure\Doctrine\ModerationTables;
use Phil\WebmentionBundle\Application\Event\MentionHeld;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Infrastructure\Moderation\MentionTarget;
use Phil\WebmentionBundle\Infrastructure\Moderation\QueueHeldMention;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(MentionTarget::class)]
#[CoversClass(QueueHeldMention::class)]
final class ModerationTest extends TestCase
{
    private InMemoryMentionStore $store;

    private MentionTarget $target;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->target = new MentionTarget(new Mentions($this->store));
    }

    private function held(string $content = 'Nice post', ?Author $author = null): Mention
    {
        $mention = Web::mention()->verified(MentionKind::Reply, $author, $content, null, false, Web::at());
        $this->store->save($mention);

        return $mention;
    }

    public function testTheMentionsAreTheWebmentionTargets(): void
    {
        self::assertSame('webmention', $this->target->type());
        self::assertSame(MentionTarget::TYPE, $this->target->type());
    }

    public function testTheQueueShowsWhereTheMentionComesFrom(): void
    {
        $this->held();

        self::assertEquals(new TargetView('Webmention from source.example/notes/1', 'Nice post', Web::SOURCE), $this->target->describe(Web::ID));
    }

    public function testAMentionWithoutTextShowsItsAuthor(): void
    {
        $this->held('', Author::of('Ada', null));

        self::assertSame('Ada', $this->target->describe(Web::ID)?->excerpt);

        $this->held('');
        $view = $this->target->describe(Web::ID);
        self::assertInstanceOf(TargetView::class, $view);
        self::assertNull($view->excerpt);
    }

    public function testTheTitleIsCutToWhatTheQueueKeeps(): void
    {
        $this->store->save(Web::mention('https://source.example/'.str_repeat('%C3%A9', 300))->verified(MentionKind::Mention, null, '', null, false, Web::at()));

        self::assertSame(TargetView::MAX_TITLE_LENGTH, mb_strlen((string) $this->target->describe(Web::ID)?->title));
    }

    public function testAMentionRejectedGoneOrUnknownNoLongerExists(): void
    {
        self::assertNull($this->target->describe(Web::ID));

        $this->store->save(Web::mention()->unreachable());
        self::assertNull($this->target->describe(Web::ID));

        $this->store->save(Web::mention()->unlinked(true, Web::at()));
        self::assertNull($this->target->describe(Web::ID));

        $this->store->save(Web::mention()->decided(false));
        self::assertNotNull($this->target->describe(Web::ID));
    }

    #[TestWith([DecisionAction::Approve, MentionStatus::Approved])]
    #[TestWith([DecisionAction::Restore, MentionStatus::Approved])]
    #[TestWith([DecisionAction::Hide, MentionStatus::Refused])]
    #[TestWith([DecisionAction::Remove, MentionStatus::Refused])]
    #[TestWith([DecisionAction::Dismiss, MentionStatus::Held])]
    #[TestWith([DecisionAction::Warn, MentionStatus::Held])]
    public function testTheDecisionComesBack(DecisionAction $action, MentionStatus $status): void
    {
        $this->held();

        $this->target->apply(Web::ID, $action);
        $this->target->apply(Web::ID, $action);
        $this->target->apply(str_repeat('f', 32), $action);

        self::assertSame($status, $this->store->find(Web::ID)?->status);
        self::assertNull($this->store->find(str_repeat('f', 32)));
    }

    public function testAHeldMentionWaitsInTheQueue(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (ModerationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $repository = new DbalReportRepository($connection);
        $reports = new Reports($repository, new ModerationTargets([$this->target]), new Reasons(), new NoCurrentMember(), new MockClock(Web::at()));

        new QueueHeldMention($reports)(new MentionHeld($this->held()));

        $open = $repository->openOn(TargetReference::of('webmention', Web::ID));
        self::assertCount(1, $open);
        self::assertSame(ReportSource::Sandbox, $open[0]->source);
        self::assertSame(Reasons::FIRST_POST, $open[0]->reason);
        self::assertNull($open[0]->reporter);
        self::assertNull($open[0]->comment);
    }
}
