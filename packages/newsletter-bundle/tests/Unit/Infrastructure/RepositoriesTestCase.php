<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\ClickTracking;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\Enum\UnsubscribeReason;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Layout;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Dbal\DbalConsentRepository;
use Phil\NewsletterBundle\Infrastructure\Dbal\DbalSuppressionRepository;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;
use Phil\NewsletterBundle\Infrastructure\Dbal\Sql;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\TestCase;

/**
 * Every promise of the DBAL repositories, on the server a subclass gives.
 */
abstract class RepositoriesTestCase extends TestCase
{
    protected Newsletter $newsletter;

    abstract protected function newsletter(): Newsletter;

    protected function setUp(): void
    {
        $this->newsletter = $this->newsletter();
    }

    public function testLists(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $news = new MailingList('l1', Site::default(), 'news', 'News', true, 'default', $at);
        $this->newsletter->lists->save($news);
        $this->newsletter->lists->save(new MailingList('l2', Site::default(), 'events', 'Events', false, 'promo', $at));
        $this->newsletter->lists->save(new MailingList('l3', Site::of('shop'), 'news', 'Shop news', false, 'default', $at));

        $news->change('Weekly news', false, 'promo');
        $this->newsletter->lists->save($news);

        self::assertEquals($news, $this->newsletter->lists->get('l1'));
        self::assertNull($this->newsletter->lists->get('none'));
        self::assertSame('l3', $this->newsletter->lists->byKey(Site::of('shop'), 'news')?->id);
        self::assertNull($this->newsletter->lists->byKey(Site::of('other'), 'news'));
        self::assertSame(['events', 'news'], array_map(static fn (MailingList $list): string => $list->key, $this->newsletter->lists->ofSite(Site::default())));
    }

    public function testSubscribersAndMemberships(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $ada = Subscriber::restore('s1', Site::default(), 'Ada@Example.com', 'u1', SubscriberStatus::Paused, $at, $at, $at->modify('+1 day'), 2);
        $this->newsletter->subscribers->save($ada);
        $ada->resume();
        $this->newsletter->subscribers->save($ada);
        $this->newsletter->subscribers->save(new Subscriber('s2', Site::of('shop'), 'ada@example.com', 'u1', SubscriberStatus::Active, $at));

        self::assertEquals($ada, $this->newsletter->subscribers->get('s1'));
        self::assertSame('s1', $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com')?->id);
        self::assertSame('s2', $this->newsletter->subscribers->byExternalId(Site::of('shop'), 'u1')?->id);
        self::assertNull($this->newsletter->subscribers->byExternalId(Site::of('shop'), 'u2'));
        self::assertSame(['s1', 's2'], array_map(static fn (Subscriber $subscriber): string => $subscriber->id, $this->newsletter->subscribers->withExternalId('u1')));

        $this->newsletter->subscribers->save(new Subscriber('s3', Site::default(), 'bob@example.com', null, SubscriberStatus::Active, $at));
        $this->newsletter->subscribers->linkExternalId('s3', 'u3');
        $this->newsletter->subscribers->linkExternalId('s3', 'u4');
        $this->newsletter->subscribers->linkExternalId('s1', 'u4');
        self::assertSame(['u1', 'u3'], [$this->newsletter->subscribers->get('s1')?->externalId, $this->newsletter->subscribers->get('s3')?->externalId]);

        $this->newsletter->subscribers->saveMembership(new Membership('s3', 'l1', MembershipStatus::Pending, $at, pendingExternalId: 'U5'));
        $this->newsletter->subscribers->forgetPendingExternalId('u5');
        self::assertSame('U5', $this->newsletter->subscribers->membership('s3', 'l1')?->pendingExternalId);
        self::assertSame('U5', $this->newsletter->subscribers->memberships('s3')[0]->pendingExternalId);
        $this->newsletter->subscribers->forgetPendingExternalId('U5');
        self::assertNull($this->newsletter->subscribers->membership('s3', 'l1')?->pendingExternalId);

        $membership = new Membership('s1', 'l1', MembershipStatus::Pending, $at);
        $this->newsletter->subscribers->saveMembership($membership);
        $membership->activate($at->modify('+1 hour'));
        $this->newsletter->subscribers->saveMembership($membership);
        $this->newsletter->subscribers->saveMembership(new Membership('s1', 'l0', MembershipStatus::Unsubscribed, $at));
        self::assertEquals($membership, $this->newsletter->subscribers->membership('s1', 'l1'));
        self::assertNull($this->newsletter->subscribers->membership('s1', 'l9'));
        self::assertSame(['l0', 'l1'], array_map(static fn (Membership $membership): string => $membership->listId, $this->newsletter->subscribers->memberships('s1')));

        $this->newsletter->subscribers->remove('s1');
        self::assertNull($this->newsletter->subscribers->get('s1'));
        self::assertSame([], $this->newsletter->subscribers->memberships('s1'));
        self::assertNotNull($this->newsletter->subscribers->get('s2'));
    }

    public function testASoftBounceIsCountedOnceForANotice(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $subscribers = $this->newsletter->subscribers;

        foreach (['s1', 's2'] as $id) {
            $subscribers->save(new Subscriber($id, Site::default(), $id.'@example.com', null, SubscriberStatus::Active, $at));
        }

        self::assertSame([1, null, 2, null], [$subscribers->countSoftBounce('s1', 'delivery:d1'), $subscribers->countSoftBounce('s1', 'delivery:d1'), $subscribers->countSoftBounce('s1', 'delivery:D1'), $subscribers->countSoftBounce('s1', 'delivery:d1')]);
        self::assertSame([1, 2, 3], [$subscribers->countSoftBounce('s2', 'delivery:d1'), $subscribers->countSoftBounce('s2', null), $subscribers->countSoftBounce('s2', null)]);
        self::assertSame(2, $subscribers->get('s1')?->softBounces);

        self::assertNull($subscribers->countSoftBounce('gone', 'delivery:d1'));
        self::assertNull($subscribers->countSoftBounce('gone', null));
        self::assertSame([['s1', 2], ['s2', 1]], $this->notices());

        $subscribers->remove('s1');
        self::assertSame([['s2', 1]], $this->notices());
    }

    public function testRecipientsArePagedAndFiltered(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $statuses = ['a' => SubscriberStatus::Active, 'b' => SubscriberStatus::Paused, 'c' => SubscriberStatus::Paused, 'd' => SubscriberStatus::Unsubscribed, 'e' => SubscriberStatus::Bounced, 'f' => SubscriberStatus::Active, 'g' => SubscriberStatus::Active];

        foreach ($statuses as $id => $status) {
            $pausedUntil = 'b' === $id ? $at : ('c' === $id ? $at->modify('+1 day') : null);
            $this->newsletter->subscribers->save(Subscriber::restore($id, Site::default(), $id.'@example.com', null, $status, $at, null, $pausedUntil, 0));
            $this->newsletter->subscribers->saveMembership(new Membership($id, 'g' === $id ? 'other' : 'l1', 'f' === $id ? MembershipStatus::Unsubscribed : MembershipStatus::Active, $at));
        }

        self::assertSame(['a', 'b'], $this->newsletter->subscribers->recipients('l1', $at, null, 10));
        self::assertSame(['a'], $this->newsletter->subscribers->recipients('l1', $at, null, 1));
        self::assertSame(['b'], $this->newsletter->subscribers->recipients('l1', $at, 'a', 0));
        self::assertSame(['a'], $this->newsletter->subscribers->recipients('l1', $at->modify('-1 second'), null, 10));
    }

    public function testCampaignsAndLinks(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $campaign = new Campaign('c1', Site::default(), 'l1', 'Subject', 'Body', 'Pre', 'vip', 'house', 'promo', ClickTracking::PerRecipient);
        $this->newsletter->campaigns->save($campaign);
        self::assertEquals($campaign, $this->newsletter->campaigns->get('c1'));
        $campaign->schedule($at);
        $this->newsletter->campaigns->save($campaign);
        $later = new Campaign('c2', Site::default(), 'l1', 'S', 'B');
        $later->schedule($at->modify('+1 hour'));

        $this->newsletter->campaigns->save($later);
        $sent = Campaign::restore(new Campaign('c3', Site::default(), 'l1', 'S', 'B'), CampaignStatus::Sent, $at, $at);
        $this->newsletter->campaigns->save($sent);

        self::assertEquals($campaign, $this->newsletter->campaigns->get('c1'));
        self::assertEquals($sent, $this->newsletter->campaigns->get('c3'));
        self::assertNull($this->newsletter->campaigns->get('none'));
        self::assertSame(['c1'], array_map(static fn (Campaign $campaign): string => $campaign->id, $this->newsletter->campaigns->due($at)));
        self::assertSame(['c1', 'c2'], array_map(static fn (Campaign $campaign): string => $campaign->id, $this->newsletter->campaigns->due($at->modify('+1 hour'))));

        self::assertSame(0, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/a'));
        self::assertSame(1, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/b'));
        self::assertSame(0, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/a'));
        self::assertSame(0, $this->newsletter->campaigns->linkIndex('c2', 'https://example.com/b'));
        self::assertSame('https://example.com/b', $this->newsletter->campaigns->link('c1', 1));
        self::assertNull($this->newsletter->campaigns->link('c1', 2));
    }

    public function testDeliveries(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $delivery = new Delivery('d1', 's1', 'c1', null, $at);
        self::assertTrue($this->newsletter->deliveries->create($delivery));
        self::assertFalse($this->newsletter->deliveries->create(new Delivery('d1', 's9', null, 't', $at)));
        $delivery->sent($at);
        $this->newsletter->deliveries->save($delivery);
        $this->newsletter->deliveries->create(new Delivery('d2', 's1', 'c1', null, $at->modify('+1 second')));
        $this->newsletter->deliveries->create(new Delivery('d3', 's2', null, 'welcome', $at));

        self::assertEquals($delivery, $this->newsletter->deliveries->get('d1'));
        self::assertNull($this->newsletter->deliveries->get('none'));
        self::assertSame(['d1', 'd2'], array_map(static fn (Delivery $delivery): string => $delivery->id, $this->newsletter->deliveries->ofSubscriber('s1')));
        self::assertSame([DeliveryStatus::Queued->value => 1, DeliveryStatus::Sent->value => 1], $this->newsletter->deliveries->countByStatus('c1'));
        self::assertSame(2, $this->newsletter->deliveries->removeOfSubscriber('s1'));
        self::assertSame([], $this->newsletter->deliveries->ofSubscriber('s1'));
        self::assertSame('welcome', $this->newsletter->deliveries->get('d3')?->template);
    }

    public function testADeliveryStillToSendIsClaimedOnce(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $failed = new Delivery('d2', 's1', 'c1', null, $at);
        $failed->failed();

        $this->newsletter->deliveries->create(new Delivery('d1', 's1', 'c1', null, $at));
        $this->newsletter->deliveries->create($failed);

        $sent = new Delivery('d3', 's1', 'c1', null, $at);
        $sent->sent($at);

        $this->newsletter->deliveries->create($sent);

        self::assertTrue($this->newsletter->deliveries->claim('d1', $at));
        self::assertFalse($this->newsletter->deliveries->claim('d1', $at));
        self::assertTrue($this->newsletter->deliveries->claim('d2', $at));
        self::assertFalse($this->newsletter->deliveries->claim('d3', $at));
        self::assertFalse($this->newsletter->deliveries->claim('none', $at));
        self::assertSame(DeliveryStatus::Sending, $this->newsletter->deliveries->get('d1')?->status);
        self::assertSame(1, $this->newsletter->deliveries->get('d2')?->attempts);
        self::assertSame([DeliveryStatus::Sending->value => 2, DeliveryStatus::Sent->value => 1], $this->newsletter->deliveries->countByStatus('c1'));

        $this->newsletter->deliveries->save(new Delivery('d1', 's1', 'c1', null, $at));

        self::assertTrue($this->newsletter->deliveries->claim('d1', $at));
    }

    public function testTheDeliveriesOfAStoppedWorkerAreInterruptedOnceThenQueuedAgain(): void
    {
        $deliveries = $this->newsletter->deliveries;
        $at = new DateTimeImmutable('@1800000000');
        $limit = $at->modify('+1 hour');
        $day = $at->modify('+1 day');
        $ids = static fn (array $closed): array => array_map(static fn (Delivery $delivery): string => $delivery->id.' '.$delivery->status->value, $closed);

        foreach (['first', 'second', 'later', 'queued', 'saved', 'before-1', 'before-2'] as $i => $id) {
            $deliveries->create(new Delivery($id, 's1', 'c1', null, $at->modify('+'.$i.' seconds'), 'r1'));
        }

        foreach (['first' => 0, 'second' => 0, 'later' => 1, 'saved' => 0, 'before-1' => 0, 'before-2' => 0] as $id => $seconds) {
            self::assertTrue($deliveries->claim($id, $limit->modify('+'.($seconds - 1).' seconds')));
        }

        $saved = $deliveries->get('saved');
        self::assertInstanceOf(Delivery::class, $saved);
        $saved->sent($limit);

        $deliveries->save($saved);
        self::assertNull($this->newsletter->connection->fetchOne("SELECT claimed_at FROM phil_newsletter_delivery WHERE id = 'saved'"), 'Saving ends the claim.');
        // Claimed before the version that keeps when.
        $this->newsletter->connection->executeStatement("UPDATE phil_newsletter_delivery SET claimed_at = NULL WHERE id LIKE 'before-%'");

        self::assertSame(['first interrupted'], $ids($deliveries->interrupt($limit, $at, 1)), 'The oldest first.');
        self::assertSame(['second interrupted', 'before-1 interrupted'], $ids($deliveries->interrupt($limit, $at->modify('+6 seconds'), 10)));
        self::assertSame([], $deliveries->interrupt($limit, $at, 10));
        self::assertSame(['before-2 interrupted'], $ids($deliveries->interrupt($limit, $day, 10)));
        self::assertSame(['interrupted' => 4, 'queued' => 1, 'sending' => 1, 'sent' => 1], $deliveries->countByStatus('c1'));
        self::assertFalse($deliveries->claim('first', $day));
        self::assertSame([null], $this->newsletter->connection->fetchFirstColumn("SELECT DISTINCT claimed_at FROM phil_newsletter_delivery WHERE status = 'interrupted'"));

        $deliveries->create(new Delivery('other', 's1', 'c1', null, $at, 'r2'));
        $deliveries->claim('other', $at);
        $deliveries->interrupt($limit, $at, 1);
        self::assertSame(0, $deliveries->requeueInterrupted('none'));
        self::assertSame(4, $deliveries->requeueInterrupted('r1'));
        self::assertSame(0, $deliveries->requeueInterrupted('r1'));
        self::assertSame(['before-1', 'before-2', 'first', 'queued', 'second'], $deliveries->pendingOfRun('r1', null, 10));
        self::assertSame('interrupted', $deliveries->get('other')?->status->value);
    }

    public function testTheOldDeliveriesArePurgedButThoseOfARunStillQueuing(): void
    {
        $n = $this->newsletter;
        $before = $n->clock->now();
        $queuing = new SendRun('queuing', 'c1', 1, $before);
        $paused = new SendRun('paused', 'c1', 2, $before);
        $paused->pause(PauseReason::Operator, $before);

        $queued = new SendRun('queued', 'c1', 3, $before);
        $queued->queuedAll(9, $before);

        $cancelled = new SendRun('cancelled', 'c1', 4, $before);
        $cancelled->cancel($before);

        foreach ([$queuing, $paused, $queued, $cancelled] as $run) {
            $n->runs->create($run);
        }

        foreach (['queuing', 'paused', 'queued', 'cancelled', 'gone', null] as $i => $run) {
            $n->deliveries->create(new Delivery('of-'.($run ?? 'none'), 's1', 'c1', null, $before->modify('-'.(9 - $i).' days'), $run));
        }

        $n->deliveries->create(new Delivery('limit', 's1', 'c1', null, $before));

        self::assertSame(1, $n->deliveries->purge($before, 1));
        self::assertNull($n->deliveries->get('of-queued'), 'The oldest first.');
        self::assertSame(3, $n->deliveries->purge($before, 10));
        self::assertSame(['limit', 'of-paused', 'of-queuing'], $n->connection->fetchFirstColumn('SELECT id FROM phil_newsletter_delivery ORDER BY id'));
        self::assertSame(0, $n->deliveries->purge($before, 10));
    }

    public function testTheOldClicksOfARecipientArePurgedAndTheTotalsStay(): void
    {
        $engagement = $this->newsletter->engagement;
        $before = $this->newsletter->clock->now();
        $engagement->countClick('c1', 0);

        foreach (['-9 days', '-8 days', '-8 days', '-1 second', '+0 seconds'] as $i => $when) {
            $engagement->recordRecipientClick('c1', $i, 's1', $before->modify($when));
        }

        $links = static fn (): array => array_column($engagement->recipientClicks('s1'), 'link');
        self::assertSame(1, $engagement->purgeRecipientClicks($before, 1));
        self::assertSame([1, 2, 3, 4], $links());
        self::assertSame(2, $engagement->purgeRecipientClicks($before, 1), 'Those of one second go together.');
        self::assertSame(1, $engagement->purgeRecipientClicks($before, 10));
        self::assertSame([4], $links());
        self::assertSame(0, $engagement->purgeRecipientClicks($before, 10));
        self::assertSame([0 => 1], $engagement->clicks('c1'));
    }

    public function testTheAuthorAndTheApprovalOfACampaign(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $campaign = new Campaign('c1', Site::default(), 'l1', 'Subject', 'Body', author: 'ann@example.com');
        $this->newsletter->campaigns->save($campaign);
        self::assertEquals($campaign, $this->newsletter->campaigns->get('c1'));

        $campaign->approve('bob@example.com', $at, true, Layout::of(null));
        $this->newsletter->campaigns->save($campaign);
        $stored = $this->newsletter->campaigns->get('c1');
        self::assertEquals($campaign, $stored);
        self::assertSame(['ann@example.com', 'bob@example.com', 1_800_000_000], [$stored?->author, $stored?->approval?->approver, $stored?->approval?->approvedAt->getTimestamp()]);

        $campaign->edit('Subject', 'Another body', '', null, null, null, ClickTracking::Aggregate);
        $this->newsletter->campaigns->save($campaign);
        self::assertNull($this->newsletter->campaigns->get('c1')?->approval);
    }

    /**
     * Kept for as long as the campaign may be approved, the case of each identifier told apart.
     */
    public function testTheEditorsOfACampaign(): void
    {
        $campaign = new Campaign('c1', Site::default(), 'l1', 'Subject', 'Body', author: 'ann');

        foreach (['bob', 'Bob', 'ann'] as $editor) {
            $campaign->edit('Subject', 'Body', '', null, null, null, ClickTracking::Aggregate, $editor);
            $this->newsletter->campaigns->save($campaign);
        }

        self::assertEqualsCanonicalizing(['Bob', 'ann', 'bob'], $this->newsletter->campaigns->get('c1')?->editors);

        $this->newsletter->campaigns->save(new Campaign('c2', Site::default(), 'l1', 'Subject', 'Body'));
        self::assertSame([], $this->newsletter->campaigns->get('c2')?->editors);

        $campaign->schedule(new DateTimeImmutable('@1800000000'));
        $this->newsletter->campaigns->save($campaign);
        self::assertCount(3, $this->newsletter->campaigns->due(new DateTimeImmutable('@1800000000'))[0]->editors);
        $campaign->start(false);
        $this->newsletter->campaigns->save($campaign);
        self::assertSame([], $this->newsletter->campaigns->get('c1')?->editors);
    }

    public function testTheLayoutOfASendRun(): void
    {
        $at = new DateTimeImmutable('@1800000000');

        foreach (['r1' => '<p>{{ content }}</p>', 'r2' => '', 'r3' => null] as $id => $layout) {
            $this->newsletter->runs->create(new SendRun($id, $id, 1, $at), $layout);
            self::assertSame($layout, $this->newsletter->runs->layout($id));
        }

        self::assertNull($this->newsletter->runs->layout('none'));
    }

    public function testTheStalledSendRuns(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $runs = $this->newsletter->runs;

        foreach (['sending' => CampaignStatus::Sending, 'sent' => CampaignStatus::Sent] as $id => $status) {
            $this->newsletter->campaigns->save(Campaign::restore(new Campaign($id, Site::default(), 'l1', 'Subject', 'Body'), $status, null, null));
        }

        $queued = new SendRun('queued', 'sending', 1, $at);
        $queued->queuedAll(1, $at);

        $paused = new SendRun('paused', 'sending', 2, $at);
        $paused->pause(PauseReason::Operator, $at);

        foreach ([$queued, $paused, new SendRun('b', 'sending', 3, $at), new SendRun('a', 'sending', 4, $at), new SendRun('old', 'sending', 5, $at->modify('-1 second')), new SendRun('recent', 'sending', 6, $at->modify('+1 second')), new SendRun('done', 'sent', 1, $at)] as $run) {
            $runs->create($run);
        }

        $ids = static fn (int $after): array => array_map(static fn (SendRun $run): string => $run->id, $runs->stalled($at, $at->modify('+'.$after.' seconds')));
        self::assertSame(['a', 'b'], $ids(0));
        self::assertSame(['a', 'b', 'recent'], $ids(1));

        self::assertFalse($runs->askAgain('b', $at->modify('-1 second'), $at));
        self::assertTrue($runs->askAgain('b', $at, $at->modify('+900 seconds')));
        self::assertFalse($runs->askAgain('b', $at->modify('+899 seconds'), $at->modify('+900 seconds')));
        self::assertSame(['a', 'recent'], $ids(899));
        self::assertSame(['a', 'b', 'recent'], $ids(900));
        self::assertTrue($runs->askAgain('b', $at->modify('+900 seconds'), $at->modify('+1800 seconds')));
    }

    public function testTheSendRunsPausedAutomaticallyAreCounted(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        self::assertSame(0, $this->newsletter->runs->countPausedAutomatically());

        foreach (PauseReason::cases() as $number => $reason) {
            $run = new SendRun('r'.$number, 'c1', $number + 1, $at);
            $run->pause($reason, $at);
            $this->newsletter->runs->create($run);
        }

        $cancelled = new SendRun('cancelled', 'c2', 1, $at);
        $cancelled->pause(PauseReason::Bounces, $at);
        $cancelled->cancel($at);

        $this->newsletter->runs->create($cancelled);

        self::assertSame(\count(PauseReason::cases()) - 1, $this->newsletter->runs->countPausedAutomatically());
    }

    /**
     * Each write that follows a wait changes only what it is about, and brings nobody back.
     */
    public function testTheWritesOfASubscriberChangeNothingElse(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $subscribers = $this->newsletter->subscribers;

        foreach (['over' => [SubscriberStatus::Paused, $at], 'paused' => [SubscriberStatus::Paused, $at->modify('+1 second')], 'left' => [SubscriberStatus::Unsubscribed, null], 'complained' => [SubscriberStatus::Complained, null]] as $id => [$status, $until]) {
            $subscribers->save(Subscriber::restore($id, Site::default(), $id.'@example.com', null, $status, $at, null, $until, 2));
        }

        $subscribers->save(Subscriber::restore('other', Site::default(), 'other@example.com', null, SubscriberStatus::Paused, $at, null, $at, 2));

        foreach (['over', 'paused', 'left', 'complained', 'forgotten'] as $id) {
            $subscribers->messageAccepted($id, $at);
        }

        self::assertSame([[SubscriberStatus::Active, null, 0], [SubscriberStatus::Paused, 1_800_000_001, 0], [SubscriberStatus::Unsubscribed, null, 0], [SubscriberStatus::Complained, null, 0], [null, null, null]], $this->states());

        self::assertSame([SubscriberStatus::Paused, 2], [$subscribers->get('other')?->status, $subscribers->get('other')?->softBounces]);
        self::assertSame(1, $subscribers->countSoftBounce('over', null));

        foreach (['over', 'left', 'complained', 'forgotten'] as $id) {
            $read = new Subscriber($id, Site::default(), 'old@example.com', 'u1', SubscriberStatus::Active, $at);
            $read->bounced();
            $subscribers->saveSuppressed($read);
        }

        self::assertSame([SubscriberStatus::Bounced, SubscriberStatus::Paused, SubscriberStatus::Bounced, SubscriberStatus::Complained, null], array_column($this->states(), 0));
        self::assertSame(['over@example.com', null], [$subscribers->get('over')?->email, $subscribers->get('over')?->externalId]);
    }

    /**
     * @return list<array{?SubscriberStatus, ?int, ?int}>
     *
     * @phpstan-impure
     */
    private function states(): array
    {
        return array_map(function (string $id): array {
            $subscriber = $this->newsletter->subscribers->get($id);

            return [$subscriber?->status, $subscriber?->pausedUntil?->getTimestamp(), $subscriber?->softBounces];
        }, ['over', 'paused', 'left', 'complained', 'forgotten']);
    }

    public function testARefusalChangesOnlyASubscriptionStillPending(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $later = $at->modify('+1 minute');

        foreach ([MembershipStatus::Pending, MembershipStatus::Active, MembershipStatus::Unsubscribed] as $status) {
            $this->newsletter->subscribers->saveMembership(new Membership('s1', $status->value, $status, $at, $at, 'u1'));
        }

        $this->newsletter->subscribers->saveMembership(new Membership('s2', 'pending', MembershipStatus::Pending, $at));
        $statuses = [];

        foreach (['pending', 'active', 'unsubscribed', 'none'] as $list) {
            $membership = new Membership('s1', $list, MembershipStatus::Pending, $at);
            $membership->refuse($later);
            $this->newsletter->subscribers->saveRefused($membership);
            $statuses[] = $this->newsletter->subscribers->membership('s1', $list)?->status;
        }

        self::assertSame([MembershipStatus::Refused, MembershipStatus::Active, MembershipStatus::Unsubscribed, null], $statuses);
        self::assertSame(MembershipStatus::Pending, $this->newsletter->subscribers->membership('s2', 'pending')?->status);
        $refused = $this->newsletter->subscribers->membership('s1', 'pending');
        self::assertSame([$later->getTimestamp(), null, $at->getTimestamp()], [$refused?->changedAt->getTimestamp(), $refused?->pendingExternalId, $refused?->confirmationSentAt?->getTimestamp()]);
    }

    public function testADeliverySavedIsNeitherBroughtBackNorTakenOutOfItsBounce(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $deliveries = $this->newsletter->deliveries;
        $deliveries->create(new Delivery('d1', 's1', 'c1', null, $at));

        $read = $deliveries->get('d1');
        $bounced = $deliveries->get('d1');
        self::assertInstanceOf(Delivery::class, $read);
        self::assertInstanceOf(Delivery::class, $bounced);

        $bounced->bounced();
        $deliveries->save($bounced);
        $read->sent($at);
        $deliveries->save($read);
        self::assertSame(DeliveryStatus::Bounced, $deliveries->get('d1')?->status);

        $deliveries->removeOfSubscriber('s1');
        $deliveries->save($read);
        self::assertNull($deliveries->get('d1'));
    }

    public function testSendRuns(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $first = new SendRun(SendRun::idFor('c1', 1), 'c1', 1, $at);
        self::assertTrue($this->newsletter->runs->create($first));
        self::assertFalse($this->newsletter->runs->create(new SendRun(SendRun::idFor('c1', 1), 'c9', 1, $at->modify('+1 day'))));
        self::assertTrue($this->newsletter->runs->create(new SendRun(SendRun::idFor('c1', 2), 'c1', 2, $at)));
        $this->newsletter->runs->create(new SendRun(SendRun::idFor('c2', 1), 'c2', 1, $at));
        self::assertEquals($first, $this->newsletter->runs->get($first->id));
        self::assertNull($this->newsletter->runs->get('none'));
        self::assertSame([1, 2], array_map(static fn (SendRun $run): int => $run->number, $this->newsletter->runs->ofCampaign('c1')));

        foreach ([SendRunCounter::Sent, SendRunCounter::Sent, SendRunCounter::Failed, SendRunCounter::Skipped, SendRunCounter::Bounced, SendRunCounter::Complained] as $counter) {
            $this->newsletter->runs->add($first->id, $counter);
        }

        $this->newsletter->runs->add($first->id, SendRunCounter::Skipped, 3);
        $first->queuedAll(9, $at->modify('+1 minute'));
        $this->newsletter->runs->queuedAll($first);
        $stored = $this->newsletter->runs->get($first->id);
        self::assertInstanceOf(SendRun::class, $stored);
        self::assertSame([9, 60, 2, 1, 4, 1, 1], [$stored->queued, ($stored->queuedAt?->getTimestamp() ?? 0) - $at->getTimestamp(), $stored->count(SendRunCounter::Sent), $stored->count(SendRunCounter::Failed), $stored->count(SendRunCounter::Skipped), $stored->count(SendRunCounter::Bounced), $stored->count(SendRunCounter::Complained)]);
        self::assertSame(0, $this->newsletter->runs->get(SendRun::idFor('c1', 2))?->count(SendRunCounter::Sent));

        $stored->pause(PauseReason::Bounces, $at->modify('+2 minutes'));
        self::assertTrue($this->newsletter->runs->transition($stored, SendRunStatus::Running));
        self::assertFalse($this->newsletter->runs->transition($stored, SendRunStatus::Running));
        $paused = $this->newsletter->runs->get($first->id);
        self::assertSame([SendRunStatus::Paused, PauseReason::Bounces, 120], [$paused?->status, $paused?->pauseReason, ($paused?->pausedAt?->getTimestamp() ?? 0) - $at->getTimestamp()]);

        $stored->resume();
        self::assertTrue($this->newsletter->runs->transition($stored, SendRunStatus::Paused));
        $resumed = $this->newsletter->runs->get($first->id);
        self::assertInstanceOf(SendRun::class, $resumed);
        self::assertEquals($stored, $resumed);
        self::assertSame([SendRunCounter::Sent->value => 2, SendRunCounter::Failed->value => 1, SendRunCounter::Bounced->value => 1, SendRunCounter::Complained->value => 1], $resumed->baseline());
        self::assertSame([null, null, 0], [$resumed->pauseReason, $resumed->pausedAt, $resumed->sinceResume(SendRunCounter::Sent)]);

        $stored->cancel($at->modify('+3 minutes'));
        self::assertTrue($this->newsletter->runs->transition($stored, SendRunStatus::Running));
        self::assertSame(180, ($this->newsletter->runs->get($first->id)?->endedAt?->getTimestamp() ?? 0) - $at->getTimestamp());
    }

    public function testTheRecentMessagesOfASenderProfileAndTheirComplaints(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $this->newsletter->lists->save(new MailingList('l1', Site::default(), 'news', 'News', true, 'default', $at));
        $this->newsletter->lists->save(new MailingList('l2', Site::default(), 'offers', 'Offers', true, 'promo', $at));

        foreach ([['c1', 'l1', null, 0], ['c2', 'l2', 'default', 60], ['c3', 'l2', null, 0], ['c4', 'l1', 'promo', 0], ['c5', 'l1', null, -1]] as $index => [$id, $list, $profile, $offset]) {
            $this->newsletter->campaigns->save(new Campaign($id, Site::default(), $list, 'Hello', 'Hi', senderProfile: $profile));
            $run = new SendRun(SendRun::idFor($id, 1), $id, 1, $at->modify($offset.' seconds'));
            $this->newsletter->runs->create($run);
            $this->newsletter->runs->add($run->id, SendRunCounter::Sent, 10 ** $index);
            $this->newsletter->runs->add($run->id, SendRunCounter::Complained, 2 * 10 ** $index);
        }

        self::assertSame(11, $this->newsletter->runs->totalOfProfile('default', SendRunCounter::Sent, $at));
        self::assertSame(22, $this->newsletter->runs->totalOfProfile('default', SendRunCounter::Complained, $at));
        self::assertSame(1100, $this->newsletter->runs->totalOfProfile('promo', SendRunCounter::Sent, $at));
        self::assertSame(0, $this->newsletter->runs->totalOfProfile('none', SendRunCounter::Sent, $at));
    }

    public function testTheHistoryOfASenderProfileStaysWithTheProfileARunKeeps(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $list = new MailingList('l1', Site::default(), 'news', 'News', true, 'default', $at);
        $this->newsletter->lists->save($list);
        $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), 'l1', 'Hello', 'Hi'));

        foreach ([['r1', 'c1', 'default'], ['r2', 'c1', null], ['r3', 'gone', 'default'], ['r4', 'gone', null]] as $index => [$id, $campaign, $profile]) {
            $run = new SendRun($id, $campaign, $index + 1, $at, $profile);
            $this->newsletter->runs->create($run);
            $this->newsletter->runs->add($id, SendRunCounter::Sent, 10 ** $index);
            self::assertSame($profile, $this->newsletter->runs->get($id)?->senderProfile);
        }

        self::assertSame(111, $this->newsletter->runs->totalOfProfile('default', SendRunCounter::Sent, $at));

        $list->change('News', true, 'promo');
        $this->newsletter->lists->save($list);

        self::assertSame(101, $this->newsletter->runs->totalOfProfile('default', SendRunCounter::Sent, $at));
        self::assertSame(10, $this->newsletter->runs->totalOfProfile('promo', SendRunCounter::Sent, $at), 'A run that keeps no profile counts under the one its list names now.');
    }

    public function testASendRunIsKeptWithItsCountsAtItsLastResumption(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $counts = [SendRunCounter::Sent->value => 90, SendRunCounter::Failed->value => 80, SendRunCounter::Skipped->value => 70, SendRunCounter::Bounced->value => 60, SendRunCounter::Complained->value => 50];
        $baseline = [SendRunCounter::Sent->value => 9, SendRunCounter::Failed->value => 8, SendRunCounter::Bounced->value => 7, SendRunCounter::Complained->value => 6];
        $run = SendRun::restore(new SendRun('r1', 'c1', 1, $at), SendRunStatus::Running, null, 0, $counts, $baseline, null, null, null);
        $this->newsletter->runs->create($run);
        $this->newsletter->runs->create(new SendRun('r2', 'c2', 1, $at));

        self::assertEquals($run, $this->newsletter->runs->get('r1'));

        $run->pause(PauseReason::Operator, $at);
        $this->newsletter->runs->transition($run, SendRunStatus::Running);
        self::assertSame($baseline, $this->newsletter->runs->get('r1')?->baseline());

        $this->newsletter->runs->queuedAll($run);
        self::assertNull($this->newsletter->runs->get('r1')?->queuedAt);
        $run->queuedAll(5, $at);
        $this->newsletter->runs->queuedAll($run);
        self::assertSame([5, 0], [$this->newsletter->runs->get('r1')?->queued, $this->newsletter->runs->get('r2')?->queued]);
    }

    public function testTheDeliveriesOfASendRun(): void
    {
        $at = new DateTimeImmutable('@1800000000');

        foreach (['d3', 'd1', 'd4', 'd2', 'd5'] as $id) {
            $this->newsletter->deliveries->create(new Delivery($id, 's-'.$id, 'c1', null, $at, 'r1'));
        }

        $this->newsletter->deliveries->create(new Delivery('d0', 's0', 'c1', null, $at, 'r2'));
        $sent = new Delivery('d5', 's-d5', 'c1', null, $at, 'r1');
        $sent->sent($at);

        $this->newsletter->deliveries->save($sent);
        $failed = new Delivery('d4', 's-d4', 'c1', null, $at, 'r1');
        $failed->failed();

        $this->newsletter->deliveries->save($failed);

        self::assertSame('r1', $this->newsletter->deliveries->get('d1')?->runId);
        self::assertSame(5, $this->newsletter->deliveries->countOfRun('r1'));
        self::assertSame(0, $this->newsletter->deliveries->countOfRun('none'));
        self::assertSame(['d1', 'd2'], $this->newsletter->deliveries->pendingOfRun('r1', null, 2));
        self::assertSame(['d3', 'd4'], $this->newsletter->deliveries->pendingOfRun('r1', 'd2', 2));
        self::assertSame([], $this->newsletter->deliveries->pendingOfRun('r1', 'd4', 2));
        self::assertSame(4, $this->newsletter->deliveries->skipPendingOfRun('r1'));
        self::assertSame([], $this->newsletter->deliveries->pendingOfRun('r1', null, 10));
        self::assertSame([DeliveryStatus::Queued, DeliveryStatus::Sent, DeliveryStatus::Skipped], [$this->newsletter->deliveries->get('d0')?->status, $this->newsletter->deliveries->get('d5')?->status, $this->newsletter->deliveries->get('d4')?->status]);
    }

    public function testTemplatesOfASiteComeBeforeSharedOnes(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $shared = new Template('welcome', null, 'Shared', 'shared', $at);
        $own = new Template('welcome', Site::of('shop'), 'Own', 'own', $at);
        $this->newsletter->templates->save($shared);
        $this->newsletter->templates->save($own);

        $own->change('Own 2', 'own 2', $at->modify('+1 day'));
        $this->newsletter->templates->save($own);

        self::assertEquals($own, $this->newsletter->templates->find(Site::of('shop'), 'welcome'));
        self::assertEquals($shared, $this->newsletter->templates->find(Site::default(), 'welcome'));
        self::assertNull($this->newsletter->templates->find(Site::default(), 'other'));
        $this->newsletter->templates->remove(Site::of('shop'), 'welcome');
        self::assertEquals($shared, $this->newsletter->templates->find(Site::of('shop'), 'welcome'));
        $this->newsletter->templates->remove(null, 'welcome');
        self::assertNull($this->newsletter->templates->find(Site::of('shop'), 'welcome'));
    }

    public function testEngagement(): void
    {
        $at = new DateTimeImmutable('2026-11-13 23:30:00 UTC');
        $this->newsletter->engagement->countClick('c1', 0);
        $this->newsletter->engagement->countClick('c1', 0);
        $this->newsletter->engagement->countClick('c1', 2);
        $this->newsletter->engagement->countClick('c2', 0);
        self::assertSame([0 => 2, 2 => 1], $this->newsletter->engagement->clicks('c1'));
        self::assertSame([], $this->newsletter->engagement->clicks('none'));

        $this->newsletter->engagement->recordRecipientClick('c1', 0, 's1', $at);
        $this->newsletter->engagement->recordRecipientClick('c1', 0, 's1', $at);
        $this->newsletter->engagement->recordRecipientClick('c1', 1, 's1', $at->modify('+1 second'));

        $clicks = $this->newsletter->engagement->recipientClicks('s1');
        self::assertSame([['c1', 0, $at->getTimestamp()], ['c1', 1, $at->getTimestamp() + 1]], array_map(static fn (array $click): array => [$click['campaign'], $click['link'], $click['at']->getTimestamp()], $clicks));
        self::assertSame(2, $this->newsletter->engagement->forgetRecipientClicks('s1'));
        self::assertSame([], $this->newsletter->engagement->recipientClicks('s1'));

        $this->newsletter->engagement->countUnsubscribeReason(Site::default(), 'l1', UnsubscribeReason::TooFrequent, $at);
        $this->newsletter->engagement->countUnsubscribeReason(Site::default(), 'l1', UnsubscribeReason::TooFrequent, $at->modify('+20 minutes'));
        $this->newsletter->engagement->countUnsubscribeReason(Site::default(), null, UnsubscribeReason::TooFrequent, $at);
        $this->newsletter->engagement->countUnsubscribeReason(Site::default(), null, UnsubscribeReason::Other, $at->modify('-2 days'));
        $this->newsletter->engagement->countUnsubscribeReason(Site::of('shop'), null, UnsubscribeReason::Other, $at);
        self::assertSame(['too_frequent' => 3], $this->newsletter->engagement->unsubscribeReasons(Site::default(), $at->modify('-20 minutes')));
        self::assertSame(['other' => 1, 'too_frequent' => 3], $this->newsletter->engagement->unsubscribeReasons(Site::default(), $at->modify('-2 days')));
        self::assertSame([], $this->newsletter->engagement->unsubscribeReasons(Site::default(), $at->modify('+2 days')));
    }

    public function testSuppressionsAreKeptAsKeyedHashes(): void
    {
        $this->newsletter->suppressions->suppress(Site::default(), 'ada@example.com', SuppressionReason::Bounced);
        $this->newsletter->suppressions->suppress(Site::default(), 'ada@example.com', SuppressionReason::Complained);

        self::assertTrue($this->newsletter->suppressions->isSuppressed(Site::default(), 'ada@example.com'));
        self::assertFalse($this->newsletter->suppressions->isSuppressed(Site::of('shop'), 'ada@example.com'));
        self::assertFalse($this->newsletter->suppressions->isSuppressed(Site::default(), 'bob@example.com'));
        $rows = $this->newsletter->connection->fetchAllAssociative('SELECT email_hash, reason FROM phil_newsletter_suppression');
        self::assertCount(1, $rows);
        self::assertSame(hash_hmac('sha256', "default\0ada@example.com", Newsletter::KEY), $rows[0]['email_hash']);
        self::assertSame('bounced', $rows[0]['reason']);
    }

    public function testAnAddressSuppressedUnderAFormerKeyStaysSo(): void
    {
        $connection = $this->newsletter->connection;
        $clock = $this->newsletter->clock;
        $this->newsletter->suppressions->suppress(Site::default(), 'ada@example.com', SuppressionReason::Complained);
        $rotated = new DbalSuppressionRepository($connection, $clock, 'the-new-key-of-sixteen-bytes', ['an-older-key-of-sixteen-bytes', Newsletter::KEY]);

        self::assertFalse(new DbalSuppressionRepository($connection, $clock, 'the-new-key-of-sixteen-bytes')->isSuppressed(Site::default(), 'ada@example.com'));
        self::assertSame(SuppressionReason::Complained, $rotated->reason(Site::default(), 'ada@example.com'));
        self::assertFalse($rotated->isSuppressed(Site::of('shop'), 'ada@example.com'));

        $rotated->suppress(Site::default(), 'ada@example.com', SuppressionReason::Bounced);
        $rotated->suppress(Site::default(), 'bob@example.com', SuppressionReason::Bounced);
        self::assertSame(SuppressionReason::Complained, $rotated->reason(Site::default(), 'ada@example.com'));
        self::assertEqualsCanonicalizing(
            [hash_hmac('sha256', "default\0ada@example.com", Newsletter::KEY), hash_hmac('sha256', "default\0bob@example.com", 'the-new-key-of-sixteen-bytes')],
            $connection->fetchFirstColumn('SELECT email_hash FROM phil_newsletter_suppression'),
        );
    }

    public function testAHistoryKeptUnderAFormerKeyIsFoundThenMovesWithTheNextRecord(): void
    {
        $connection = $this->newsletter->connection;
        $now = $this->newsletter->clock->now();
        $given = new ConsentRecord('l1', ConsentAct::Given, new ConsentEvidence(ConsentSource::Application), $now->modify('-2 days'));
        $withdrawn = new ConsentRecord('l1', ConsentAct::Withdrawn, new ConsentEvidence(ConsentSource::Unsubscribe), $now->modify('-1 day'));

        foreach (['ada@example.com', 'bob@example.com'] as $email) {
            $this->newsletter->consents->add(Site::default(), $email, $given);
        }

        $rotated = new DbalConsentRepository($connection, 'the-new-key-of-sixteen-bytes', ['an-older-key-of-sixteen-bytes', Newsletter::KEY]);
        self::assertEquals([$given], $rotated->history(Site::default(), 'ada@example.com'));
        self::assertSame([], new DbalConsentRepository($connection, 'the-new-key-of-sixteen-bytes')->history(Site::default(), 'ada@example.com'));

        $rotated->add(Site::default(), 'ada@example.com', $withdrawn);
        self::assertEquals([$given, $withdrawn], $rotated->history(Site::default(), 'ada@example.com'));
        self::assertSame([], $this->newsletter->consents->history(Site::default(), 'ada@example.com'));
        self::assertEquals([$given], $this->newsletter->consents->history(Site::default(), 'bob@example.com'), 'The history of another address stays where it was.');

        // Left under two keys, the consent would never be purged with the withdrawal that ends it.
        self::assertSame(1, $rotated->purgeWithdrawnBefore($now, 10));
        self::assertSame([], $rotated->history(Site::default(), 'ada@example.com'));
    }

    public function testTheSubscriptionsNobodyConfirmedAreReadAndRemovedOnlyWhileTheyWait(): void
    {
        $subscribers = $this->newsletter->subscribers;
        $before = $this->newsletter->clock->now();
        $save = static function (string $id, MembershipStatus $status, string $changed, ?string $sent = null) use ($subscribers, $before): Membership {
            $membership = new Membership($id, 'l1', $status, $before->modify($changed), null === $sent ? null : $before->modify($sent));
            $subscribers->saveMembership($membership);

            return $membership;
        };

        $save('newer', MembershipStatus::Refused, '-1 second');
        $older = $save('older', MembershipStatus::Pending, '-9 days', '-1 second');
        $save('limit', MembershipStatus::Pending, '+0 seconds');
        $save('sent-late', MembershipStatus::Pending, '-9 days', '+0 seconds');
        $save('active', MembershipStatus::Active, '-9 days');
        $save('left', MembershipStatus::Unsubscribed, '-9 days');

        $ids = static fn (int $limit): array => array_map(static fn (Membership $membership): string => $membership->subscriberId, $subscribers->unconfirmed($before, $limit));
        self::assertSame(['older', 'newer'], $ids(10));
        self::assertSame(['older'], $ids(1));

        $save('older', MembershipStatus::Active, '-1 second');
        self::assertFalse($subscribers->removeUnconfirmed($older, $before), 'Confirmed since it was read.');
        $save('older', MembershipStatus::Pending, '-9 days');
        self::assertTrue($subscribers->removeUnconfirmed($older, $before));
        self::assertNull($subscribers->membership('older', 'l1'));
        self::assertSame(['newer'], $ids(10));
    }

    public function testTheSubscriptionsLeftAreReadAndRemovedOnlyWhileTheyStaySo(): void
    {
        $subscribers = $this->newsletter->subscribers;
        $before = $this->newsletter->clock->now();
        $save = static function (string $id, MembershipStatus $status, string $changed) use ($subscribers, $before): Membership {
            $membership = new Membership($id, 'l1', $status, $before->modify($changed));
            $subscribers->saveMembership($membership);

            return $membership;
        };

        $save('newer', MembershipStatus::Unsubscribed, '-1 second');
        $older = $save('older', MembershipStatus::Unsubscribed, '-9 days');
        $save('limit', MembershipStatus::Unsubscribed, '+0 seconds');
        $save('active', MembershipStatus::Active, '-9 days');
        $save('pending', MembershipStatus::Pending, '-9 days');

        $ids = static fn (int $limit): array => array_map(static fn (Membership $membership): string => $membership->subscriberId, $subscribers->ended($before, $limit));
        self::assertSame(['older', 'newer'], $ids(10));
        self::assertSame(['older'], $ids(1));
        self::assertSame(['older'], $ids(0), 'One at least.');

        $save('older', MembershipStatus::Active, '-1 second');
        self::assertFalse($subscribers->removeEnded($older, $before), 'Subscribed again since it was read.');
        $save('older', MembershipStatus::Unsubscribed, '-9 days');
        self::assertTrue($subscribers->removeEnded($older, $before));
        self::assertNull($subscribers->membership('older', 'l1'));
        self::assertSame(['newer'], $ids(10));
    }

    public function testWhoDidNothingSinceAMomentAndMayReceiveIsInactive(): void
    {
        $n = $this->newsletter;
        $now = $n->clock->now();
        $before = $now->modify('-18 months');
        $queued = $now->modify('-30 days');
        $old = $before->modify('-1 second');
        $save = static function (string $id, ?DateTimeImmutable $acted, SubscriberStatus $status = SubscriberStatus::Active, MembershipStatus $membership = MembershipStatus::Active, ?DateTimeImmutable $since = null, ?DateTimeImmutable $pausedUntil = null) use ($n, $old): void {
            $n->subscribers->save(Subscriber::restore($id, Site::default(), $id.'@example.com', null, $status, $old, $old, $pausedUntil, 0));
            $n->subscribers->saveMembership(new Membership($id, 'l1', $membership, $since ?? $old));

            if ($acted instanceof DateTimeImmutable) {
                $n->subscribers->recordAction($id, $acted);
            }
        };

        $save('a-silent', $old);
        $save('b-limit', $before);
        $save('c-before-this-version', null);
        $save('d-subscribed-since', null, since: $before);
        $save('e-pause-over', $old, SubscriberStatus::Paused, pausedUntil: $now);
        $save('f-paused', $old, SubscriberStatus::Paused, pausedUntil: $now->modify('+1 second'));
        $save('g-bounced', $old, SubscriberStatus::Bounced);
        $save('h-without-list', $old, membership: MembershipStatus::Pending);
        $save('i-asked', $old);
        $n->subscribers->markAskedToStay('i-asked', $now);
        $save('j-queued', $old);
        $n->deliveries->create(Inactivity::delivery('j-queued', $queued));
        $save('k-queued-long-ago', $old);
        $n->deliveries->create(Inactivity::delivery('k-queued-long-ago', $queued->modify('-1 second')));
        $save('l-campaign', $old);
        $n->deliveries->create(new Delivery('d1', 'l-campaign', 'c1', null, $now));
        $save('m-other-list-since', null);
        $n->subscribers->saveMembership(new Membership('m-other-list-since', 'l2', MembershipStatus::Unsubscribed, $now));

        self::assertSame(['a-silent', 'c-before-this-version', 'e-pause-over', 'k-queued-long-ago', 'l-campaign', 'm-other-list-since'], $n->subscribers->inactive($before, $now, $queued, 20));
        self::assertSame(['a-silent'], $n->subscribers->inactive($before, $now, $queued, 0), 'One at least.');
        self::assertSame(['a-silent', 'c-before-this-version'], $n->subscribers->inactive($before, $now, $queued, 2));
    }

    public function testAnAnswerAndTheEndOfASilenceExcludeEachOther(): void
    {
        $subscribers = $this->newsletter->subscribers;
        $now = $this->newsletter->clock->now();

        foreach (['first' => SubscriberStatus::Active, 'second' => SubscriberStatus::Paused, 'gone' => SubscriberStatus::Unsubscribed, 'later' => SubscriberStatus::Active] as $id => $status) {
            $subscribers->save(Subscriber::restore($id, Site::default(), $id.'@example.com', null, $status, $now, $now, $now, 0));
            $subscribers->markAskedToStay($id, match ($id) {
                'first' => $now->modify('-1 hour'),
                'later' => $now,
                default => $now->modify('-1 second'),
            });
        }

        self::assertSame(['first', 'second'], $subscribers->unanswered($now, 10));
        self::assertSame(['first'], $subscribers->unanswered($now, 0), 'One at least.');
        self::assertFalse($subscribers->claimUnanswered('later', $now));
        self::assertTrue($subscribers->claimUnanswered('first', $now));
        self::assertFalse($subscribers->claimUnanswered('first', $now), 'Taken already.');

        $subscribers->recordAction('second', $now);
        self::assertFalse($subscribers->claimUnanswered('second', $now), 'Answered.');
        $second = $subscribers->get('second');
        self::assertInstanceOf(Subscriber::class, $second);
        self::assertSame([$now->getTimestamp(), null], [$second->actedAt?->getTimestamp(), $second->stayAskedAt]);

        $subscribers->save($second);
        $subscribers->markAskedToStay('second', $now);
        $subscribers->save($second);
        self::assertSame($now->getTimestamp(), $subscribers->get('second')?->stayAskedAt?->getTimestamp(), 'Another change does not write over it.');
    }

    public function testConsentsAreKeptInOrderUnderAKeyedHashOfTheAddress(): void
    {
        $consents = $this->newsletter->consents;
        $now = $this->newsletter->clock->now();
        $requested = new ConsentRecord('l1', ConsentAct::Requested, new ConsentEvidence(ConsentSource::Form, 'Je veux recevoir « Nouvelles ».', '2026-12'), $now, 'Nouvelles');
        $given = new ConsentRecord('l1', ConsentAct::Given, new ConsentEvidence(ConsentSource::Confirmation), $now);
        $earlier = new ConsentRecord('l2', ConsentAct::Given, new ConsentEvidence(ConsentSource::Application, implied: ImpliedConsent::NonBusinessRelationship), $now->modify('-1 day'));

        foreach ([$requested, $given, $earlier] as $record) {
            $consents->add(Site::default(), 'ada@example.com', $record);
        }

        self::assertEquals([$earlier, $requested, $given], $consents->history(Site::default(), 'ada@example.com'));
        self::assertSame([], $consents->history(Site::of('shop'), 'ada@example.com'));
        self::assertSame([], $consents->history(Site::default(), 'bob@example.com'));
        self::assertSame([hash_hmac('sha256', "default\0ada@example.com", Newsletter::KEY)], $this->newsletter->connection->fetchFirstColumn('SELECT DISTINCT email_hash FROM phil_newsletter_consent'));
    }

    public function testOnlyTheHistoriesWithdrawnLongAgoArePurgedTheOldestFirst(): void
    {
        $consents = $this->newsletter->consents;
        $before = $this->newsletter->clock->now();
        $add = static function (string $email, string $list, ConsentAct $act, string $when, string $site = 'default') use ($consents, $before): void {
            $consents->add(Site::of($site), $email, new ConsentRecord($list, $act, new ConsentEvidence(ConsentSource::Application), $before->modify($when)));
        };

        $add('older@example.com', 'l1', ConsentAct::Given, '-9 days');
        $add('older@example.com', 'l1', ConsentAct::Withdrawn, '-8 days');
        $add('older@example.com', 'l2', ConsentAct::Given, '-9 days');
        $add('older@example.com', 'l1', ConsentAct::Given, '-9 days', 'shop');
        $add('old@example.com', 'l1', ConsentAct::Given, '-3 days');
        $add('old@example.com', 'l1', ConsentAct::Withdrawn, '-1 second');
        $add('limit@example.com', 'l1', ConsentAct::Withdrawn, '+0 seconds');
        $add('back@example.com', 'l1', ConsentAct::Withdrawn, '-5 days');
        $add('back@example.com', 'l1', ConsentAct::Given, '-5 days');
        $add('later@example.com', 'l1', ConsentAct::Withdrawn, '-5 days');
        $add('later@example.com', 'l1', ConsentAct::Requested, '-4 days');

        $lists = static fn (string $email, string $site = 'default'): array => array_map(static fn (ConsentRecord $record): string => $record->listId, $consents->history(Site::of($site), $email));

        self::assertSame(1, $consents->purgeWithdrawnBefore($before, 1));
        self::assertSame([['l2'], ['l1'], ['l1', 'l1']], [$lists('older@example.com'), $lists('older@example.com', 'shop'), $lists('old@example.com')]);

        self::assertSame(1, $consents->purgeWithdrawnBefore($before, 10));
        self::assertSame([[], ['l1'], ['l1', 'l1'], ['l1', 'l1']], [$lists('old@example.com'), $lists('limit@example.com'), $lists('back@example.com'), $lists('later@example.com')]);
        self::assertSame(0, $consents->purgeWithdrawnBefore($before, 10));
    }

    public function testAListKeepsItsDoubleOptInAsOneOrZero(): void
    {
        $at = new DateTimeImmutable('@1800000000');
        $this->newsletter->lists->save(new MailingList('l1', Site::default(), 'a', 'A', true, 'default', $at));
        $this->newsletter->lists->save(new MailingList('l2', Site::default(), 'b', 'B', false, 'default', $at));

        self::assertEquals(['l1' => 1, 'l2' => 0], $this->newsletter->connection->fetchAllKeyValue('SELECT id, double_opt_in FROM phil_newsletter_list'));
        self::assertTrue($this->newsletter->lists->get('l1')?->doubleOptIn);
        self::assertFalse($this->newsletter->lists->get('l2')?->doubleOptIn);
    }

    public function testTheDaysOfTheReasonsAreMidnightsOfUtc(): void
    {
        $at = new DateTimeImmutable('2026-11-13 23:30:45 UTC');

        $this->newsletter->engagement->countUnsubscribeReason(Site::default(), 'l1', UnsubscribeReason::TooFrequent, $at);
        $this->newsletter->engagement->countUnsubscribeReason(Site::default(), null, UnsubscribeReason::Other, new DateTimeImmutable('2026-11-14 01:30:45 America/Toronto'));

        self::assertEquals([
            ['l1', 'too_frequent', new DateTimeImmutable('2026-11-13 00:00:00 UTC')->getTimestamp()],
            ['', 'other', new DateTimeImmutable('2026-11-14 00:00:00 UTC')->getTimestamp()],
        ], array_map(static fn (array $row): array => [$row['list_id'], $row['reason'], $row['day']], $this->newsletter->connection->fetchAllAssociative('SELECT list_id, reason, day FROM phil_newsletter_unsubscribe_reason ORDER BY day')));
    }

    public function testForgettingOneSubscriberKeepsTheOthers(): void
    {
        $at = new DateTimeImmutable('@1800000000');

        foreach (['s1', 's2'] as $id) {
            $this->newsletter->subscribers->save(new Subscriber($id, Site::default(), $id.'@example.com', null, SubscriberStatus::Active, $at));
            $this->newsletter->subscribers->saveMembership(new Membership($id, 'l1', MembershipStatus::Active, $at));
            $this->newsletter->engagement->recordRecipientClick('c1', 0, $id, $at);
        }

        self::assertSame(1, $this->newsletter->engagement->forgetRecipientClicks('s1'));
        $this->newsletter->subscribers->remove('s1');

        self::assertCount(1, $this->newsletter->engagement->recipientClicks('s2'));
        self::assertNotNull($this->newsletter->subscribers->membership('s2', 'l1'));
        self::assertNotNull($this->newsletter->subscribers->get('s2'));
    }

    public function testAKnownLinkKeepsItsIndex(): void
    {
        self::assertSame(0, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/a'));
        self::assertSame(1, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/b'));
        self::assertSame(1, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/b'));
        self::assertSame(2, $this->newsletter->campaigns->linkIndex('c1', 'https://example.com/c'));
        self::assertEquals(3, $this->newsletter->connection->fetchOne('SELECT COUNT(*) FROM phil_newsletter_link WHERE campaign_id = ?', ['c1']));
    }

    public function testTheReasonOfASuppressionIsTheFirstOne(): void
    {
        $suppressions = $this->newsletter->suppressions;

        foreach (SuppressionReason::cases() as $reason) {
            $suppressions->suppress(Site::default(), $reason->value.'@example.com', $reason);
            $suppressions->suppress(Site::default(), $reason->value.'@example.com', SuppressionReason::Bounced);
            self::assertSame($reason, $suppressions->reason(Site::default(), $reason->value.'@example.com'));
        }

        self::assertNull($suppressions->reason(Site::default(), 'ada@example.com'));
        $this->newsletter->connection->executeStatement("UPDATE phil_newsletter_suppression SET reason = 'by the desk'");
        self::assertNull($suppressions->reason(Site::default(), 'bounced@example.com'));
        self::assertTrue($suppressions->isSuppressed(Site::default(), 'bounced@example.com'));
    }

    /**
     * @return list<array{string, int}> the subscribers and how many notices each keeps
     */
    private function notices(): array
    {
        return array_map(
            static fn (array $row): array => [Sql::string($row['subscriber_id']), Sql::integer($row['notices'])],
            $this->newsletter->connection->fetchAllAssociative('SELECT subscriber_id, COUNT(*) AS notices FROM '.NewsletterSchema::SOFT_BOUNCES.' GROUP BY subscriber_id ORDER BY subscriber_id'),
        );
    }
}
