<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Override;
use Phil\BounceParser\BounceKind;
use Phil\BounceParser\BounceParser;
use Phil\NewsletterBundle\Application\ApprovalPolicy;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Campaigns;
use Phil\NewsletterBundle\Application\Event\CampaignApproved;
use Phil\NewsletterBundle\Application\Event\SendRunCompleted;
use Phil\NewsletterBundle\Application\Event\SendRunPaused;
use Phil\NewsletterBundle\Application\Event\SendRunResumed;
use Phil\NewsletterBundle\Application\Exception\ApprovalRefused;
use Phil\NewsletterBundle\Application\Exception\MailNotSent;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Handler\DispatchDueCampaignsHandler;
use Phil\NewsletterBundle\Application\Handler\SendCampaignHandler;
use Phil\NewsletterBundle\Application\Handler\SendDeliveryHandler;
use Phil\NewsletterBundle\Application\ListRecipients;
use Phil\NewsletterBundle\Application\Message\DispatchDueCampaigns;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Application\Sending\SenderProfile;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Application\Tracking\ClickTracker;
use Phil\NewsletterBundle\Domain\Contract\SendRunRepository;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\BreakerPolicy;
use Phil\NewsletterBundle\Domain\ValueObject\Layout;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Site\ConfiguredSite;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\NewsletterBundle\Tests\Unit\Fixture\ScriptedThrottle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(SendRuns::class)]
#[CoversClass(Campaigns::class)]
#[CoversClass(DispatchDueCampaignsHandler::class)]
#[CoversClass(Campaign::class)]
#[CoversClass(ApprovalPolicy::class)]
#[CoversClass(ApprovalRefused::class)]
#[CoversClass(SendCampaignHandler::class)]
#[CoversClass(SendDeliveryHandler::class)]
#[CoversClass(BounceHandler::class)]
#[CoversClass(SendCampaign::class)]
#[CoversClass(CampaignApproved::class)]
#[CoversClass(SendRunPaused::class)]
#[CoversClass(SendRunResumed::class)]
#[CoversClass(SendRunCompleted::class)]
final class SendRunsTest extends TestCase
{
    private Newsletter $newsletter;

    private MailingList $list;

    /** @var list<string> */
    private array $granted = [];

    private TokenStorage $tokens;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->list = $this->newsletter->list('news', false);
        $this->tokens = new TokenStorage();
    }

    public function testACampaignIsApprovedByTheSignedInUserOfTheRoleAndRecorded(): void
    {
        $campaign = $this->campaign('c1', 'ann');
        $this->signIn('bob', 'ROLE_NEWSLETTER_APPROVER');
        $this->newsletter->clock->modify('+5 minutes');

        $this->campaigns(new ApprovalPolicy(fourEyes: true))->approve($campaign);

        $stored = $this->newsletter->campaigns->get('c1');
        self::assertSame(['bob', $this->newsletter->clock->now()->getTimestamp()], [$stored?->approval?->approver, $stored?->approval?->approvedAt->getTimestamp()]);
        self::assertEquals([new CampaignApproved('c1', $this->newsletter->clock->now())], $this->events(CampaignApproved::class));

        $this->campaigns()->withdrawApproval($campaign);
        self::assertNull($this->newsletter->campaigns->get('c1')?->approval);
    }

    public function testAnApprovalIsRefusedWithoutTheRoleASignedInUserOrAnotherPairOfEyes(): void
    {
        $campaign = $this->campaign('c1', 'ann');
        $refusals = [
            'Approving a campaign takes the role "ROLE_EDITOR".' => fn () => new Campaigns($this->newsletter->campaigns, $this->newsletter->deliveries, $this->newsletter->engagement, $this->newsletter->bus, $this->newsletter->clock, $this->newsletter->sendRuns(), new ApprovalPolicy(role: 'ROLE_EDITOR'))->approve($campaign),
            'Approving a campaign takes the role "ROLE_NEWSLETTER_APPROVER".' => fn () => $this->campaigns()->approve($campaign),
        ];

        foreach ($refusals as $message => $approve) {
            $this->refused($message, $approve);
        }

        $this->granted = ['ROLE_NEWSLETTER_APPROVER'];
        $this->refused('A campaign is approved by a signed-in user.', fn () => $this->campaigns()->approve($campaign));

        $this->signIn('ann', 'ROLE_NEWSLETTER_APPROVER');
        $this->refused('Under the four-eyes rule, a campaign is approved by someone who neither wrote nor edited it.', fn () => $this->campaigns(new ApprovalPolicy(fourEyes: true))->approve($campaign));
        $this->refused('Under the four-eyes rule, a campaign is approved by someone who neither wrote nor edited it.', fn () => $this->campaigns(new ApprovalPolicy(fourEyes: true))->approve($this->campaign('c2')));
        self::assertNull($this->newsletter->campaigns->get('c1')?->approval);
        self::assertSame([], $this->events(CampaignApproved::class));

        $this->campaigns()->approve($campaign);
        self::assertSame('ann', $this->newsletter->campaigns->get('c1')?->approval?->approver);

        $this->expectException(InvalidNewsletterValue::class);
        $this->expectExceptionMessageIsOrContains('The role that approves campaigns is not blank.');
        new ApprovalPolicy(role: ' ');
    }

    #[TestWith(['ann'])]
    #[TestWith([null])]
    public function testTheFourEyesRuleIsHeldBeforeTheCampaignIsAskedToApprove(?string $author): void
    {
        $this->signIn('ann', 'ROLE_NEWSLETTER_APPROVER');

        $this->expectException(ApprovalRefused::class);
        $this->campaigns(new ApprovalPolicy(fourEyes: true))->approve($this->campaign('c1', $author));
    }

    public function testWithoutTheFourEyesRuleAnyApproverApprovesWithOrWithoutAListener(): void
    {
        $this->signIn('bob', 'ROLE_NEWSLETTER_APPROVER');
        $campaign = $this->campaign('c1', 'ann');
        $this->campaigns(withEvents: false)->approve($campaign);

        self::assertSame('bob', $campaign->approval?->approver);
    }

    public function testAnApplicationWithoutATokenStorageHasNoSignedInApprover(): void
    {
        $this->granted = ['ROLE_NEWSLETTER_APPROVER'];

        $this->expectException(ApprovalRefused::class);
        $this->expectExceptionMessageIs('A campaign is approved by a signed-in user.');
        $this->campaigns(withTokens: false)->approve($this->campaign('c1', 'ann'));
    }

    public function testACampaignAwaitingItsApprovalIsNeitherSentNorStartedAtItsTime(): void
    {
        $this->subscribe('ada@example.com');
        $draft = $this->campaign('c1');
        $this->refused('A campaign is sent once it is approved.', fn () => $this->campaigns()->sendNow($draft));
        self::assertSame(CampaignStatus::Draft, $this->newsletter->campaigns->get('c1')?->status);
        self::assertSame([], $this->newsletter->runs->ofCampaign('c1'));

        $this->campaignHandler()(new SendCampaign('c1'));
        self::assertSame(CampaignStatus::Draft, $this->newsletter->campaigns->get('c1')?->status);
        self::assertSame([], $this->newsletter->bus->messages(SendDelivery::class));

        $waiting = $this->campaign('c2');
        $approved = $this->campaign('c3');
        $approved->approve('ann', $this->newsletter->clock->now(), false);
        $this->campaigns()->schedule($waiting, $this->newsletter->clock->now());
        $this->campaigns()->schedule($approved, $this->newsletter->clock->now());

        new DispatchDueCampaignsHandler($this->campaigns())(new DispatchDueCampaigns());
        self::assertSame(CampaignStatus::Scheduled, $this->newsletter->campaigns->get('c2')?->status);
        self::assertSame(CampaignStatus::Sending, $this->newsletter->campaigns->get('c3')?->status);
        self::assertSame(0, $this->campaigns()->startDue());
        self::assertSame(1, $this->campaigns(new ApprovalPolicy(required: false))->startDue());
        self::assertSame(CampaignStatus::Sending, $this->newsletter->campaigns->get('c2')?->status);

        $this->campaigns()->schedule($this->approved('c4'), $this->newsletter->clock->now());
        self::assertSame(1, $this->campaigns(new ApprovalPolicy(required: false))->startDue(), 'An approval nobody asks for holds nothing back.');
    }

    public function testAPauseWithoutCountsSaysNone(): void
    {
        $paused = new SendRunPaused('r1', 'c1', PauseReason::Operator, $this->newsletter->clock->now());

        self::assertSame([0, 0, 0, 0], [$paused->sent, $paused->failed, $paused->bounced, $paused->complained]);
    }

    public function testASendRunQueuesEachRecipientOnceCountsWhatBecameOfThemAndCompletes(): void
    {
        $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $carl = $this->subscribe('carl@example.com');
        $campaign = $this->approved('c1');

        $this->campaigns()->sendNow($campaign);
        $id = SendRun::idFor('c1', 1);
        self::assertEquals([new SendCampaign('c1', $id)], $this->newsletter->bus->messages(SendCampaign::class));
        self::assertSame([1], array_map(static fn (SendRun $run): int => $run->number, $this->runs()->ofCampaign('c1')));
        self::assertSame(SendRunStatus::Running, $this->runs()->get($id)->status);

        $this->campaignHandler()(new SendCampaign('c1', $id));
        $this->campaignHandler()(new SendCampaign('c1', $id));
        $run = $this->runs()->get($id);
        self::assertSame([3, $this->newsletter->clock->now()->getTimestamp()], [$run->queued, $run->queuedAt?->getTimestamp()]);
        self::assertSame($id, $this->newsletter->deliveries->get(Delivery::idFor('c1', $carl->id))?->runId);
        self::assertCount(3, $this->newsletter->bus->messages(SendDelivery::class));

        $this->newsletter->subscriptions->leave($carl->id, $this->list->id);
        $this->deliverAll();
        $this->deliverAll();

        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Completed, 2, 1, 0], [$run->status, $run->count(SendRunCounter::Sent), $run->count(SendRunCounter::Skipped), $run->count(SendRunCounter::Failed)]);
        self::assertSame($this->newsletter->clock->now()->getTimestamp(), $run->endedAt?->getTimestamp());
        self::assertEquals([new SendRunCompleted($id, 'c1', $this->newsletter->clock->now())], $this->events(SendRunCompleted::class));
        self::assertCount(2, $this->newsletter->mailer->sent);
    }

    /**
     * What goes out is what was approved, the template that lays the campaign out included.
     */
    public function testACampaignWhoseTemplateChangedSinceItsApprovalWaitsForAnother(): void
    {
        $this->signIn('bob', 'ROLE_NEWSLETTER_APPROVER');
        $this->template('<p>{{ content }}</p>');

        foreach (['c1', 'c2'] as $id) {
            $campaign = new Campaign($id, Site::default(), $this->list->id, 'Hello', 'Hi', template: 'house', author: 'ann');
            $this->campaigns()->approve($campaign);
            $this->campaigns()->schedule($campaign, $this->newsletter->clock->now());
        }

        $this->campaigns()->schedule($this->approved('c3'), $this->newsletter->clock->now());
        $this->template('<p>{{ content }} Buy now</p>');

        self::assertSame(1, $this->campaigns()->startDue(), 'The campaigns due after them are not held back.');
        self::assertSame([CampaignStatus::Scheduled, CampaignStatus::Scheduled, CampaignStatus::Sending], array_map(fn (string $id): ?CampaignStatus => $this->newsletter->campaigns->get($id)?->status, ['c1', 'c2', 'c3']));
        self::assertSame([], $this->newsletter->runs->ofCampaign('c1'));
        $this->refused('The template of the campaign changed since its approval: it is sent once it is approved again.', fn () => $this->campaigns()->sendNow($this->campaigns()->get('c1')));

        $logger = new RecordingLogger();
        $this->campaignHandler(logger: $logger)(new SendCampaign('c1'));
        self::assertSame(CampaignStatus::Scheduled, $this->newsletter->campaigns->get('c1')?->status);
        self::assertSame([['error', 'The campaign {campaign} is not sent: it awaits its approval, or its template changed since.', ['campaign' => 'c1']]], $logger->records);

        $this->campaigns()->approve($this->campaigns()->get('c1'));
        $this->campaigns()->sendNow($this->campaigns()->get('c1'));
        self::assertSame(CampaignStatus::Sending, $this->newsletter->campaigns->get('c1')?->status);
    }

    /**
     * Some readers would get what nobody approved, others not.
     */
    public function testEveryMessageOfARunTakesTheLayoutItStartedWith(): void
    {
        $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $this->subscribe('cy@example.com');
        $this->template('<p>First {{ content }}</p>');
        $campaign = new Campaign('c1', Site::default(), $this->list->id, 'Hello', 'Hi', template: 'house');
        $this->campaigns(new ApprovalPolicy(required: false))->sendNow($campaign);
        $this->template('<p>Second {{ content }}</p>');
        $this->campaignHandler()(new SendCampaign('c1', SendRun::idFor('c1', 1)));
        [$first, $second, $third] = $this->newsletter->bus->messages(SendDelivery::class);

        $this->deliveryHandler()($first);
        $this->newsletter->templates->remove(null, 'house');
        $this->deliveryHandler()($second);
        $this->newsletter->connection->executeStatement('UPDATE phil_newsletter_send_run SET layout = NULL');
        $this->template('<p>Third {{ content }}</p>');
        $this->deliveryHandler()($third);

        self::assertSame(['First', 'First', 'Third'], $this->layouts(), 'A run started before it kept its layout takes the template as it stands.');
    }

    public function testATemplateWrittenDuringTheRunDoesNotReplaceTheHouseLayout(): void
    {
        $this->subscribe('ada@example.com');
        $campaign = new Campaign('c1', Site::default(), $this->list->id, 'Hello', 'Hi', template: 'house');
        $this->campaigns(new ApprovalPolicy(required: false))->sendNow($campaign);
        $this->template('<p>Second {{ content }}</p>');
        $this->campaignHandler()(new SendCampaign('c1', SendRun::idFor('c1', 1)));

        $this->deliverAll();

        self::assertSame([''], $this->layouts());
        self::assertStringContainsString('Hi', (string) $this->newsletter->mailer->sent[0]->getHtmlBody());
    }

    /**
     * A campaign kept as being sent whose run was lost takes a new one only as it was approved.
     */
    public function testACampaignBeingSentWithoutARunStartsOneOnlyAsApproved(): void
    {
        $this->subscribe('ada@example.com');
        $this->template('<p>First</p>');
        $layout = $this->runs()->layoutOf($campaign = new Campaign('c1', Site::default(), $this->list->id, 'Hello', 'Hi', template: 'house', author: 'ann'));
        $this->assertInstanceOf(Layout::class, $layout);
        $campaign->approve('bob', $this->newsletter->clock->now(), true, $layout);
        $campaign->start(true, $layout);

        $this->newsletter->campaigns->save($campaign);
        $this->template('<p>Second</p>');

        $this->campaignHandler()(new SendCampaign('c1', 'lost'));
        self::assertSame([[], CampaignStatus::Sending], [$this->newsletter->runs->ofCampaign('c1'), $this->newsletter->campaigns->get('c1')?->status]);

        $this->template('<p>First</p>');
        $this->campaignHandler()(new SendCampaign('c1', 'lost'));
        self::assertSame([1, CampaignStatus::Sent], [\count($this->newsletter->runs->ofCampaign('c1')), $this->newsletter->campaigns->get('c1')?->status]);
    }

    /**
     * The queue refused, or lost, the message that has a worker queue the messages of the campaign.
     */
    public function testACampaignNobodyQueuesIsAskedForAgainAfterAQuarterOfAnHour(): void
    {
        $this->subscribe('ada@example.com');
        $this->newsletter->bus->failures = 1;

        try {
            $this->campaigns()->sendNow($this->approved('c1'));
            self::fail('Expected the queue to refuse.');
        } catch (TransportException) {
        }

        $id = SendRun::idFor('c1', 1);
        $tick = fn () => new DispatchDueCampaignsHandler($this->campaigns())(new DispatchDueCampaigns());
        $asked = fn (): int => \count($this->newsletter->bus->messages(SendCampaign::class));
        $this->newsletter->clock->modify('+899 seconds');
        $tick();
        self::assertSame(0, $asked());

        $this->newsletter->clock->modify('+1 second');
        $tick();
        $tick();
        self::assertEquals([new SendCampaign('c1', $id)], $this->newsletter->bus->messages(SendCampaign::class), 'Once for each quarter of an hour.');

        $this->newsletter->clock->modify('+899 seconds');
        self::assertSame(0, $this->campaigns()->askForStalled());
        $this->newsletter->clock->modify('+1 second');
        self::assertSame(1, $this->campaigns()->askForStalled());
        self::assertSame(2, $asked());

        $this->campaignHandler()(new SendCampaign('c1', $id));
        $this->newsletter->clock->modify('+1 hour');
        self::assertSame(0, $this->campaigns()->askForStalled());
        $this->deliverAll();
        self::assertSame(SendRunStatus::Completed, $this->runs()->get($id)->status);
    }

    /**
     * Nobody knows whether the message left: it is not sent again by itself.
     */
    public function testAMessageWhoseWorkerStoppedIsClosedAfterAnHourAndItsRunCompletes(): void
    {
        $ada = $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $id = $this->queued();
        $deliveryId = Delivery::idFor('c1', $ada->id);
        self::assertTrue($this->newsletter->deliveries->claim($deliveryId, $this->newsletter->clock->now()));
        $this->deliverAll();

        $status = fn (): ?string => $this->newsletter->deliveries->get($deliveryId)?->status->value;
        $this->newsletter->clock->modify('+1 hour');
        new DispatchDueCampaignsHandler($this->campaigns())(new DispatchDueCampaigns());
        self::assertSame(['sending', SendRunStatus::Running], [$status(), $this->runs()->get($id)->status]);

        $this->newsletter->clock->modify('+1 second');
        $logger = new RecordingLogger();
        $tick = new DispatchDueCampaignsHandler($this->campaigns(logger: $logger));
        $tick(new DispatchDueCampaigns());
        $tick(new DispatchDueCampaigns());
        $this->deliverAll();

        $run = $this->runs()->get($id);
        self::assertSame(['interrupted', SendRunStatus::Completed, 1, 1], [$status(), $run->status, $run->count(SendRunCounter::Sent), $run->count(SendRunCounter::Skipped)]);
        self::assertSame(['bob@example.com'], $this->recipients());
        self::assertSame([['warning', ['count' => 1, 'run' => $id]]], array_map(static fn (array $record): array => [$record[0], $record[2]], $logger->records));
    }

    public function testAnOperatorSendsTheInterruptedMessagesOfARunAgainOnce(): void
    {
        $ada = $this->subscribe('ada@example.com');
        $id = $this->queued();
        $deliveryId = Delivery::idFor('c1', $ada->id);
        $this->newsletter->deliveries->claim($deliveryId, $this->newsletter->clock->now());
        $this->newsletter->clock->modify('+3601 seconds');
        self::assertSame(1, $this->runs()->closeInterrupted());

        self::assertSame(1, $this->runs()->sendInterrupted($id));
        self::assertSame(0, $this->runs()->get($id)->count(SendRunCounter::Skipped), 'It is no longer a message left out.');
        self::assertSame(0, $this->runs()->sendInterrupted($id));
        self::assertEquals(array_fill(0, 3, new SendDelivery($deliveryId)), $this->newsletter->bus->messages(SendDelivery::class), 'Asked for again, in case the queue lost it.');
        $this->deliverAll();

        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Completed, 1, 0], [$run->status, $run->count(SendRunCounter::Sent), $run->count(SendRunCounter::Skipped)]);
        self::assertSame(['ada@example.com'], $this->recipients());
        self::assertSame('<'.$deliveryId.'@example.com>', $this->newsletter->mailer->sent[0]->getHeaders()->get('Message-ID')?->getBodyAsString());
    }

    public function testThePausedRunKeepsItsInterruptedMessagesUntilItResumesAndACancelledOneRefuses(): void
    {
        $ada = $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $id = $this->queued();
        $this->newsletter->deliveries->claim(Delivery::idFor('c1', $ada->id), $this->newsletter->clock->now());
        $this->newsletter->clock->modify('+3601 seconds');
        $this->runs()->closeInterrupted();
        $this->runs()->pause($id);

        $asked = fn (): int => \count($this->newsletter->bus->messages(SendDelivery::class));
        self::assertSame(1, $this->runs()->sendInterrupted($id));
        self::assertSame(2, $asked());

        $this->runs()->resume($id);
        self::assertSame(4, $asked());

        $this->runs()->cancel($id);
        $this->refused('The messages of a cancelled send run are not sent again.', fn (): int => $this->runs()->sendInterrupted($id));
    }

    public function testAnInterruptedMessageOfNoRunIsClosedToo(): void
    {
        $now = $this->newsletter->clock->now();

        foreach (['d1', 'd2'] as $delivery) {
            $this->newsletter->deliveries->create(new Delivery($delivery, 's1', null, 'welcome', $now));
            $this->newsletter->deliveries->claim($delivery, $now);
        }

        $this->newsletter->clock->modify('+3601 seconds');
        $logger = new RecordingLogger();

        self::assertSame(2, $this->campaigns(logger: $logger)->closeInterrupted());
        self::assertSame([['count' => 2, 'run' => null]], array_column($logger->records, 2));
    }

    public function testACampaignLostForMoreThanADayIsLeftToAnOperator(): void
    {
        $this->subscribe('ada@example.com');
        $this->campaigns()->sendNow($this->approved('c1'));
        $this->newsletter->clock->modify('+86400 seconds');
        self::assertSame(1, $this->campaigns()->askForStalled());

        $this->newsletter->clock->modify('+1 hour');
        self::assertSame(0, $this->campaigns()->askForStalled());

        $id = SendRun::idFor('c1', 1);
        $this->runs()->pause($id);
        $this->runs()->resume($id);
        self::assertCount(3, $this->newsletter->bus->messages(SendCampaign::class));
        $this->campaignHandler()(new SendCampaign('c1', $id));
        $this->deliverAll();
        self::assertSame(SendRunStatus::Completed, $this->runs()->get($id)->status);

        $this->campaigns()->sendNow($this->approved('c2'));
        $other = SendRun::idFor('c2', 1);
        $this->campaignHandler()(new SendCampaign('c2', $other));
        $this->runs()->pause($other);
        $this->runs()->resume($other);
        self::assertCount(4, $this->newsletter->bus->messages(SendCampaign::class), 'Its messages are all queued.');
    }

    public function testACampaignWhoseRunCannotStartIsNotKeptAsBeingSent(): void
    {
        $campaign = new Campaign('c1', Site::default(), $this->list->id, 'Hello', 'Hi', author: 'ann');
        $campaign->approve('bob', $this->newsletter->clock->now(), true);

        $this->newsletter->campaigns->save($campaign);
        $this->newsletter->connection->executeStatement('DROP TABLE phil_newsletter_send_run');

        try {
            $this->campaigns()->sendNow($campaign);
            self::fail('Expected the store to refuse.');
        } catch (TableNotFoundException) {
        }

        self::assertSame(CampaignStatus::Draft, $this->newsletter->campaigns->get('c1')?->status);
    }

    public function testACampaignWithoutRecipientsCompletesItsRunOnceQueued(): void
    {
        $this->newsletter->campaigns->save($this->approved('c1'));
        $this->campaignHandler()(new SendCampaign('c1'));

        [$run] = $this->runs()->ofCampaign('c1');
        self::assertSame([SendRunStatus::Completed, 0], [$run->status, $run->queued]);
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
    }

    public function testTheCurrentRunIsTheLastOneWhileItIsStillQueuing(): void
    {
        $campaign = $this->approved('c1');
        $runs = $this->runs();

        self::assertNull($runs->current($campaign));
        $first = $runs->start($campaign);
        self::assertSame(1, $first->number);
        self::assertEquals($first, $runs->current($campaign));

        $runs->queuedAll($first->id);
        self::assertNull($runs->current($campaign), 'Its messages are all queued.');
        self::assertSame(2, $runs->start($campaign)->number);
        $runs->cancel(SendRun::idFor('c1', 2));
        self::assertNull($runs->current($campaign), 'It is cancelled.');
        self::assertSame(3, $runs->start($campaign)->number);
        self::assertSame(4, $runs->start($campaign)->number);
        self::assertSame([1, 2, 3, 4], array_map(static fn (SendRun $run): int => $run->number, $runs->ofCampaign('c1')));
        self::assertNull($runs->find('none'));
        self::assertNull($runs->status(null));
        self::assertNull($runs->status('none'));
        self::assertSame(SendRunStatus::Cancelled, $runs->status(SendRun::idFor('c1', 2)));

        $events = \count($this->newsletter->events->events);
        $runs->record(null, SendRunCounter::Sent);
        $runs->record('none', SendRunCounter::Sent);
        self::assertCount($events, $this->newsletter->events->events);
        self::assertSame(0, $runs->get($first->id)->count(SendRunCounter::Sent));

        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIsOrContains('No send run "none".');
        $runs->queuedAll('none');
    }

    public function testATransportPastItsRateLimitIsNoFailureOfTheRunAndNeverPausesIt(): void
    {
        foreach (['ada', 'bob'] as $name) {
            $this->subscribe($name.'@example.com');
        }

        $this->campaignHandler($this->runs(new BreakerPolicy(minimum: 1, transportFailureRate: 1.0)))(new SendCampaign($this->approved('c1')->id));
        $id = SendRun::idFor('c1', 1);
        $messages = $this->newsletter->bus->messages(SendDelivery::class);
        $handler = $this->deliveryHandler(new BreakerPolicy(minimum: 1, transportFailureRate: 1.0));

        foreach ($messages as $message) {
            $this->newsletter->mailer->limitedUntil = $this->newsletter->clock->now()->modify('+1 minute');
            $handler($message);
        }

        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Running, 0, 0], [$run->status, $run->count(SendRunCounter::Failed), $run->count(SendRunCounter::Sent)]);
        self::assertSame([], $this->events(SendRunPaused::class));

        foreach ($messages as $message) {
            $handler($message);
        }

        self::assertSame([SendRunStatus::Completed, 2, 0], [$this->runs()->get($id)->status, $this->runs()->get($id)->count(SendRunCounter::Sent), $this->runs()->get($id)->count(SendRunCounter::Failed)]);
    }

    public function testTransportFailuresPauseTheRunWhichHoldsItsMessagesUntilAnOperatorResumesIt(): void
    {
        foreach (['ada', 'bob', 'carl', 'dee'] as $name) {
            $this->subscribe($name.'@example.com');
        }

        $this->campaignHandler($this->runs(new BreakerPolicy(minimum: 2, transportFailureRate: 40.0)))(new SendCampaign($this->approved('c1')->id));
        $id = SendRun::idFor('c1', 1);
        $messages = $this->newsletter->bus->messages(SendDelivery::class);
        $handler = $this->deliveryHandler(new BreakerPolicy(minimum: 2, transportFailureRate: 40.0));
        $this->newsletter->mailer->failures = 2;

        foreach ([$messages[0], $messages[1]] as $message) {
            try {
                $handler($message);
                self::fail('Expected a transport failure.');
            } catch (MailNotSent) {
            }
        }

        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Paused, PauseReason::TransportFailures, 2], [$run->status, $run->pauseReason, $run->count(SendRunCounter::Failed)]);
        self::assertEquals([new SendRunPaused($id, 'c1', PauseReason::TransportFailures, $this->newsletter->clock->now(), 0, 2)], $this->events(SendRunPaused::class));

        $handler($messages[2]);
        $handler($messages[0]);
        self::assertSame([], $this->newsletter->mailer->sent, 'A paused run sends nothing.');
        self::assertSame(DeliveryStatus::Queued, $this->newsletter->deliveries->get($messages[2]->deliveryId)?->status);
        self::assertSame(0, $this->runs()->get($id)->count(SendRunCounter::Skipped));

        $before = \count($this->newsletter->bus->messages(SendDelivery::class));
        $this->runs(new BreakerPolicy(minimum: 2, transportFailureRate: 40.0))->resume($id);
        $queuedAgain = \array_slice($this->newsletter->bus->messages(SendDelivery::class), $before);
        self::assertCount(4, $queuedAgain, 'The failed and the queued messages are queued again.');
        self::assertEquals([new SendRunResumed($id, 'c1', $this->newsletter->clock->now())], $this->events(SendRunResumed::class));
        $resumed = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Running, null, 0], [$resumed->status, $resumed->pauseReason, $resumed->sinceResume(SendRunCounter::Failed)]);

        foreach ($queuedAgain as $message) {
            $handler($message);
        }

        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Completed, 4, 2], [$run->status, $run->count(SendRunCounter::Sent), $run->count(SendRunCounter::Failed)]);
        self::assertCount(1, $this->events(SendRunPaused::class));
    }

    public function testBouncesAndComplaintsAreCountedOnceAndPauseTheRun(): void
    {
        $ada = $this->subscribe('ada@example.com');
        $bob = $this->subscribe('bob@example.com');
        $breaker = new BreakerPolicy(minimum: 2, bounceRate: 40.0, complaintRate: 40.0);
        $this->campaignHandler($this->runs($breaker))(new SendCampaign($this->approved('c1')->id));
        $id = SendRun::idFor('c1', 1);
        $this->deliverAll($breaker);
        $bounces = new BounceHandler(new BounceParser(), $this->newsletter->subscribers, $this->newsletter->deliveries, $this->newsletter->suppressions, $this->newsletter->subscriptions, new ConfiguredSite(), $this->newsletter->clock, null, '', 3, $this->runs($breaker));

        $bounces->handleEvent(BounceKind::Hard, 'ada@example.com', Delivery::idFor('c1', $ada->id));
        $bounces->handleEvent(BounceKind::Hard, 'ada@example.com', Delivery::idFor('c1', $ada->id));
        $bounces->handleEvent(BounceKind::Soft, 'bob@example.com', Delivery::idFor('c1', $bob->id));
        $bounces->handleEvent(BounceKind::Hard, 'nobody@example.com', null);

        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Completed, 1, 0], [$run->status, $run->count(SendRunCounter::Bounced), $run->count(SendRunCounter::Complained)]);
        self::assertSame([], $this->events(SendRunPaused::class), 'A completed run is no longer paused.');

        $this->campaignHandler($this->runs($breaker))(new SendCampaign($this->approved('c2')->id));
        $this->deliverAll($breaker);
        $bounces->handleEvent(BounceKind::Complaint, 'ada@example.com', Delivery::idFor('c2', $ada->id));
        self::assertSame([0, 1], [$this->runs()->get(SendRun::idFor('c2', 1))->count(SendRunCounter::Complained), $this->runs()->get(SendRun::idFor('c2', 1))->count(SendRunCounter::Sent)], 'The suppressed address was no recipient: its complaint names no delivery of the run.');

        $this->newsletter->deliveries->create(new Delivery('d1', $bob->id, 'c2', null, $this->newsletter->clock->now(), 'r1'));
        $this->newsletter->deliveries->create(new Delivery('d2', $bob->id, 'c2', null, $this->newsletter->clock->now(), 'r1'));
        $this->newsletter->runs->create(SendRun::restore(new SendRun('r1', 'c2', 9, $this->newsletter->clock->now()), SendRunStatus::Running, null, 5, [SendRunCounter::Sent->value => 2], [], null, null, null));

        $bounces->handleEvent(BounceKind::Complaint, 'bob@example.com', 'd1');

        $run = $this->runs()->get('r1');
        self::assertSame([SendRunStatus::Paused, PauseReason::Complaints, 1, 0], [$run->status, $run->pauseReason, $run->count(SendRunCounter::Complained), $run->count(SendRunCounter::Bounced)]);
        self::assertEquals([new SendRunPaused('r1', 'c2', PauseReason::Complaints, $this->newsletter->clock->now(), 2, 0, 0, 1)], $this->events(SendRunPaused::class), 'What the pause was decided on.');
    }

    public function testARunSendsUnderOneProfileEvenWhenItsListOrCampaignChangesMeanwhile(): void
    {
        $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $this->campaignHandler($this->newsletter->sendRuns(profiles: $this->profiles()))(new SendCampaign($this->approved('c1')->id));
        [$first, $second] = $this->newsletter->bus->messages(SendDelivery::class);

        $this->deliveryHandler()($first);
        $this->newsletter->list('news', false, profile: 'promo');
        $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), 'list-news-default', 'Hello', 'Hi', senderProfile: 'promo'));
        $this->deliveryHandler()($second);

        self::assertSame(['news@example.com', 'news@example.com'], array_map(static fn (Email $email): string => $email->getFrom()[0]->getAddress(), $this->newsletter->mailer->sent));
    }

    public function testAnOperatorPausesAndCancelsARunWhoseMessagesAreThenSkipped(): void
    {
        foreach (['ada', 'bob', 'carl'] as $name) {
            $this->subscribe($name.'@example.com');
        }

        $this->campaignHandler()(new SendCampaign($this->approved('c1')->id));
        $id = SendRun::idFor('c1', 1);
        [$first, $second, $third] = $this->newsletter->bus->messages(SendDelivery::class);
        $this->deliveryHandler()($first);

        $this->runs()->pause($id);
        self::assertSame(PauseReason::Operator, $this->runs()->get($id)->pauseReason);
        self::assertEquals([new SendRunPaused($id, 'c1', PauseReason::Operator, $this->newsletter->clock->now(), 1)], $this->events(SendRunPaused::class));
        $this->refused('A send run that is paused cannot be paused.', fn () => $this->runs()->pause($id));

        $this->runs()->cancel($id);
        $run = $this->runs()->get($id);
        self::assertSame([SendRunStatus::Cancelled, 1, 2], [$run->status, $run->count(SendRunCounter::Sent), $run->count(SendRunCounter::Skipped)]);
        self::assertSame(DeliveryStatus::Skipped, $this->newsletter->deliveries->get($second->deliveryId)?->status);
        $this->refused('A send run that is cancelled cannot be cancelled.', fn () => $this->runs()->cancel($id));
        $this->refused('A send run that is cancelled cannot be resumed.', fn () => $this->runs()->resume($id));

        $late = $this->newsletter->deliveries->get($third->deliveryId);
        self::assertInstanceOf(Delivery::class, $late);
        $this->newsletter->deliveries->save(Delivery::restore($late, DeliveryStatus::Queued, 0, null));
        $this->deliveryHandler()($third);
        self::assertSame(DeliveryStatus::Skipped, $this->newsletter->deliveries->get($third->deliveryId)?->status);
        self::assertSame(3, $this->runs()->get($id)->count(SendRunCounter::Skipped));
        self::assertCount(1, $this->newsletter->mailer->sent);

        $this->campaignHandler()(new SendCampaign('c1', $id));
        self::assertCount(3, $this->newsletter->bus->messages(SendDelivery::class), 'The campaign is sent already.');
        self::assertSame([], $this->events(SendRunCompleted::class));
    }

    public function testACampaignWhoseRunWasCancelledWhileQueuingQueuesNothing(): void
    {
        $this->subscribe('ada@example.com');
        $campaign = $this->approved('c1');
        $campaign->start();

        $this->newsletter->campaigns->save($campaign);
        $run = $this->runs()->start($campaign);
        $this->runs()->cancel($run->id);

        $this->campaignHandler()(new SendCampaign('c1', $run->id));

        self::assertSame([], $this->newsletter->bus->messages(SendDelivery::class));
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
        self::assertNull($this->runs()->get($run->id)->queuedAt);
    }

    public function testAResumedRunQueuesAgainWhatItHoldsInPages(): void
    {
        $run = SendRun::restore(new SendRun('r1', 'c1', 1, $this->newsletter->clock->now()), SendRunStatus::Paused, PauseReason::Operator, 0, [], [], $this->newsletter->clock->now(), $this->newsletter->clock->now(), null);
        $this->newsletter->runs->create($run);

        for ($i = 0; $i <= SendRuns::PAGE; ++$i) {
            $this->newsletter->deliveries->create(new Delivery(\sprintf('d%04d', $i), 's'.$i, 'c1', null, $this->newsletter->clock->now(), 'r1'));
        }

        $this->newsletter->runs->queuedAll(SendRun::restore(new SendRun('r1', 'c1', 1, $this->newsletter->clock->now()), SendRunStatus::Paused, null, SendRuns::PAGE + 1, [], [], $this->newsletter->clock->now(), null, null));
        $this->runs()->resume('r1');

        $ids = array_map(static fn (SendDelivery $message): string => $message->deliveryId, $this->newsletter->bus->messages(SendDelivery::class));
        self::assertCount(SendRuns::PAGE + 1, $ids);
        self::assertCount(SendRuns::PAGE + 1, array_unique($ids));
        self::assertSame(SendRunStatus::Running, $this->runs()->get('r1')->status);
    }

    public function testAResumedRunWithNothingLeftCompletes(): void
    {
        $now = $this->newsletter->clock->now();
        $this->newsletter->runs->create(SendRun::restore(new SendRun('r1', 'c1', 1, $now), SendRunStatus::Paused, PauseReason::Operator, 1, [SendRunCounter::Sent->value => 1], [], $now, $now, null));

        $this->runs()->resume('r1');

        self::assertSame(SendRunStatus::Completed, $this->runs()->get('r1')->status);
        self::assertSame([], $this->newsletter->bus->messages(SendDelivery::class));
    }

    public function testARunThatTripsOnItsLastMessageStaysPaused(): void
    {
        $now = $this->newsletter->clock->now();
        $this->newsletter->runs->create(SendRun::restore(new SendRun('r1', 'c1', 1, $now), SendRunStatus::Running, null, 2, [SendRunCounter::Sent->value => 2], [], $now, null, null));

        $this->runs(new BreakerPolicy(minimum: 1))->record('r1', SendRunCounter::Complained);

        $run = $this->runs()->get('r1');
        self::assertSame([SendRunStatus::Paused, PauseReason::Complaints, null], [$run->status, $run->pauseReason, $run->endedAt]);
        self::assertSame([], $this->events(SendRunCompleted::class));
    }

    public function testAWorkerThatLosesARaceForTheStateDispatchesNothing(): void
    {
        $now = $this->newsletter->clock->now();
        $repository = $this->racingRepository();
        $runs = new SendRuns($repository, $this->newsletter->deliveries, $this->newsletter->bus, $this->newsletter->events, $this->newsletter->clock, new BreakerPolicy(minimum: 1));
        $this->newsletter->runs->create(SendRun::restore(new SendRun('done', 'c1', 1, $now), SendRunStatus::Running, null, 1, [], [], $now, null, null));
        $this->newsletter->runs->create(SendRun::restore(new SendRun('failing', 'c1', 2, $now), SendRunStatus::Running, null, 9, [], [], $now, null, null));
        $this->newsletter->runs->create(SendRun::restore(new SendRun('paused', 'c1', 3, $now), SendRunStatus::Paused, PauseReason::Operator, 9, [], [], $now, $now, null));
        $this->newsletter->runs->create(SendRun::restore(new SendRun('held', 'c1', 4, $now), SendRunStatus::Running, null, 9, [], [], null, null, null));
        $this->newsletter->deliveries->create(new Delivery('d1', 's1', 'c1', null, $now, 'paused'));
        $this->newsletter->deliveries->create(new Delivery('d2', 's1', 'c1', null, $now, 'held'));

        $runs->record('done', SendRunCounter::Sent);
        $runs->record('failing', SendRunCounter::Failed);
        $runs->resume('paused');
        $runs->pause('held');
        $runs->cancel('held');

        self::assertSame([], $this->newsletter->events->events);
        self::assertSame([], $this->newsletter->bus->messages(SendDelivery::class));
        self::assertSame(DeliveryStatus::Queued, $this->newsletter->deliveries->get('d2')?->status);
        self::assertSame(0, $this->runs()->get('held')->count(SendRunCounter::Skipped));
    }

    private function racingRepository(): SendRunRepository
    {
        return new readonly class($this->newsletter->runs) implements SendRunRepository {
            public function __construct(
                private SendRunRepository $inner,
            ) {
            }

            #[Override]
            public function create(SendRun $run, ?string $layout = null): bool
            {
                return $this->inner->create($run, $layout);
            }

            #[Override]
            public function get(string $id): ?SendRun
            {
                return $this->inner->get($id);
            }

            #[Override]
            public function ofCampaign(string $campaignId): array
            {
                return $this->inner->ofCampaign($campaignId);
            }

            #[Override]
            public function totalOfProfile(string $senderProfile, SendRunCounter $counter, DateTimeImmutable $since): int
            {
                return $this->inner->totalOfProfile($senderProfile, $counter, $since);
            }

            #[Override]
            public function add(string $runId, SendRunCounter $counter, int $by = 1): void
            {
                $this->inner->add($runId, $counter, $by);
            }

            #[Override]
            public function queuedAll(SendRun $run): void
            {
                $this->inner->queuedAll($run);
            }

            #[Override]
            public function layout(string $id): ?string
            {
                return $this->inner->layout($id);
            }

            #[Override]
            public function stalled(DateTimeImmutable $startedSince, DateTimeImmutable $askedBefore): array
            {
                return $this->inner->stalled($startedSince, $askedBefore);
            }

            #[Override]
            public function askAgain(string $id, DateTimeImmutable $askedBefore, DateTimeImmutable $now): bool
            {
                return false;
            }

            #[Override]
            public function countPausedAutomatically(): int
            {
                return $this->inner->countPausedAutomatically();
            }

            #[Override]
            public function transition(SendRun $run, SendRunStatus $from): bool
            {
                return false;
            }
        };
    }

    private function template(string $source): void
    {
        $this->newsletter->templates->save(new Template('house', null, '', $source, $this->newsletter->clock->now()));
    }

    /**
     * @return list<string> the word the layout of each message starts with, empty for the house layout
     */
    private function layouts(): array
    {
        return array_map(static fn (Email $email): string => 1 === preg_match('#^<p>(\w+) #', (string) $email->getHtmlBody(), $match) ? $match[1] : '', $this->newsletter->mailer->sent);
    }

    private function campaign(string $id, ?string $author = null): Campaign
    {
        $campaign = new Campaign($id, Site::default(), $this->list->id, 'Hello', 'Hi', author: $author);
        $this->newsletter->campaigns->save($campaign);

        return $campaign;
    }

    private function approved(string $id): Campaign
    {
        $campaign = $this->campaign($id, 'ann');
        $campaign->approve('bob', $this->newsletter->clock->now(), true);

        $this->newsletter->campaigns->save($campaign);

        return $campaign;
    }

    /**
     * Starts the campaign `c1` and queues its messages; gives the id of its run.
     */
    private function queued(): string
    {
        $this->campaigns()->sendNow($this->approved('c1'));
        $id = SendRun::idFor('c1', 1);
        $this->campaignHandler()(new SendCampaign('c1', $id));

        return $id;
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        return array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $this->newsletter->mailer->sent);
    }

    private function subscribe(string $email): Subscriber
    {
        $this->newsletter->subscriptions->subscribe($this->list, $email, Newsletter::consent());
        $subscriber = $this->newsletter->subscribers->byEmail(Site::default(), $email);
        self::assertInstanceOf(Subscriber::class, $subscriber);

        return $subscriber;
    }

    private function signIn(string $user, string ...$roles): void
    {
        $this->granted = array_values($roles);
        $this->tokens->setToken(new UsernamePasswordToken(new InMemoryUser($user, null, $this->granted), 'main', $this->granted));
    }

    private function campaigns(ApprovalPolicy $policy = new ApprovalPolicy(), bool $withTokens = true, bool $withEvents = true, ?LoggerInterface $logger = null): Campaigns
    {
        $authorization = new readonly class($this->granted) implements AuthorizationCheckerInterface {
            /**
             * @param list<string> $granted
             */
            public function __construct(
                private array $granted,
            ) {
            }

            #[Override]
            public function isGranted(mixed $attribute, mixed $subject = null, mixed $accessDecision = null): bool
            {
                return \in_array($attribute, $this->granted, true);
            }
        };

        return new Campaigns($this->newsletter->campaigns, $this->newsletter->deliveries, $this->newsletter->engagement, $this->newsletter->bus, $this->newsletter->clock, $this->newsletter->sendRuns(logger: $logger), $policy, $authorization, $withTokens ? $this->tokens : null, $withEvents ? $this->newsletter->events : null);
    }

    private function runs(?BreakerPolicy $breaker = null): SendRuns
    {
        return $this->newsletter->sendRuns($breaker);
    }

    private function campaignHandler(?SendRuns $runs = null, ?LoggerInterface $logger = null): SendCampaignHandler
    {
        return new SendCampaignHandler($this->newsletter->campaigns, $this->newsletter->deliveries, new ListRecipients($this->newsletter->subscribers), $this->newsletter->bus, $this->newsletter->clock, $runs ?? $this->runs(), logger: $logger);
    }

    private function deliveryHandler(?BreakerPolicy $breaker = null): SendDeliveryHandler
    {
        return new SendDeliveryHandler(
            $this->newsletter->deliveries,
            $this->newsletter->subscribers,
            $this->newsletter->campaigns,
            $this->newsletter->lists,
            $this->newsletter->templates,
            $this->newsletter->suppressions,
            $this->profiles(),
            new ScriptedThrottle(),
            $this->newsletter->renderer(),
            new MessageComposer(null, ''),
            new ClickTracker($this->newsletter->links, $this->newsletter->campaigns, $this->newsletter->deliveries, $this->newsletter->engagement, $this->newsletter->events, $this->newsletter->clock),
            $this->newsletter->links,
            $this->newsletter->urls(),
            $this->newsletter->mailer,
            $this->newsletter->bus,
            $this->newsletter->clock,
            $this->runs($breaker),
        );
    }

    private function profiles(): SenderProfiles
    {
        return new SenderProfiles([
            new SenderProfile('default', 'news@example.com', identity: Newsletter::identity()),
            new SenderProfile('promo', 'promo@example.com', identity: Newsletter::identity()),
        ], 'default');
    }

    private function deliverAll(?BreakerPolicy $breaker = null): void
    {
        foreach ($this->newsletter->bus->messages(SendDelivery::class) as $message) {
            $this->deliveryHandler($breaker)($message);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function events(string $class): array
    {
        return array_values(array_filter($this->newsletter->events->events, static fn (object $event): bool => $event instanceof $class));
    }

    private function refused(string $message, callable $change): void
    {
        try {
            $change();
            self::fail('Expected a refusal: '.$message);
        } catch (ApprovalRefused|InvalidNewsletterValue $refused) {
            self::assertSame($message, $refused->getMessage());
        }
    }
}
