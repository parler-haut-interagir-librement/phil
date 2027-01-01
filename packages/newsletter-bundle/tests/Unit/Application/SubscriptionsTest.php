<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use DateInterval;
use Phil\EmailAddress\EmailValidator;
use Phil\EmailAddress\Problem;
use Phil\NewsletterBundle\Application\Contract\ConfirmationThrottle;
use Phil\NewsletterBundle\Application\Event\AudienceChanged;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SiteWithoutBaseUrl;
use Phil\NewsletterBundle\Application\Exception\SubscriptionRefused;
use Phil\NewsletterBundle\Application\Message\SendConfirmation;
use Phil\NewsletterBundle\Application\SubscribeOutcome;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Enum\AudienceEventType;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\Enum\UnsubscribeReason;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\RateLimiter\SubscriptionRateLimiter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

#[CoversClass(Subscriptions::class)]
#[CoversClass(Subscriber::class)]
#[CoversClass(SubscribeOutcome::class)]
#[CoversClass(SubscriptionRefused::class)]
#[CoversClass(NotFound::class)]
#[CoversClass(AudienceChanged::class)]
final class SubscriptionsTest extends TestCase
{
    private Newsletter $newsletter;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
    }

    public function testADoubleOptInWaitsForTheConfirmation(): void
    {
        $list = $this->newsletter->list();

        self::assertSame(SubscribeOutcome::ConfirmationSent, $this->newsletter->subscriptions->subscribe($list, ' Ada@Example.COM ', Newsletter::consent(), 'user-1'));

        $subscriber = $this->subscriber('ada@example.com');
        self::assertSame('Ada@example.com', $subscriber->email);
        self::assertNull($subscriber->externalId, 'Nobody showed yet that the address is theirs.');
        self::assertSame(SubscriberStatus::Pending, $subscriber->status);
        self::assertSame(MembershipStatus::Pending, $this->newsletter->subscribers->membership($subscriber->id, $list->id)?->status);
        $confirmation = $this->newsletter->bus->messages(SendConfirmation::class);
        self::assertEquals([new SendConfirmation($subscriber->id, $list->id)], $confirmation);
        self::assertSame([AudienceEventType::Subscribed], $this->types());

        self::assertTrue($this->newsletter->subscriptions->confirm($subscriber->id, $list->id));
        self::assertFalse($this->newsletter->subscriptions->confirm($subscriber->id, $list->id));
        self::assertFalse($this->newsletter->subscriptions->confirm($subscriber->id, 'other'));
        $subscriber = $this->subscriber('ada@example.com');
        self::assertSame(SubscriberStatus::Active, $subscriber->status);
        self::assertSame(MembershipStatus::Active, $this->newsletter->subscribers->membership($subscriber->id, $list->id)?->status);
        self::assertSame([AudienceEventType::Subscribed, AudienceEventType::Confirmed], $this->types());
        $event = $this->newsletter->events->events[1];
        self::assertInstanceOf(AudienceChanged::class, $event);
        self::assertSame([$subscriber->id, 'default', $list->id, 'user-1'], [$event->subscriberId, $event->site, $event->listId, $event->externalId]);
        self::assertSame(32, \strlen($event->id()));

        self::assertSame(SubscribeOutcome::AlreadySubscribed, $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), 'user-2'));
        self::assertSame('user-1', $this->subscriber('ada@example.com')->externalId);
    }

    public function testAConfirmationIsNotSentAgainWithinTheDelay(): void
    {
        $throttle = new class implements ConfirmationThrottle {
            /** @var list<string> */
            public array $asked = [];

            public function allowsConfirmation(string $subscriberId, string $listId): bool
            {
                $this->asked[] = $subscriberId.' '.$listId;

                return 1 === \count($this->asked);
            }
        };
        $n = $this->newsletter;
        $subscriptions = new Subscriptions($n->lists, $n->subscribers, $n->suppressions, $n->deliveries, $n->engagement, $n->consents, new EmailValidator(), $n->bus, $n->events, $n->clock, $throttle);
        $list = $n->list();

        self::assertSame(SubscribeOutcome::ConfirmationSent, $subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscribeOutcome::ConfirmationDelayed, $subscriptions->subscribe($list, ' ADA@example.com ', Newsletter::consent()));

        $subscriber = $this->subscriber('ada@example.com');
        self::assertSame([$subscriber->id.' '.$list->id, $subscriber->id.' '.$list->id], $throttle->asked);
        self::assertCount(1, $n->bus->messages(SendConfirmation::class));
        self::assertSame([AudienceEventType::Subscribed], $this->types(), 'A confirmation not sent announces nothing.');
        self::assertSame(SubscriberStatus::Pending, $subscriber->status);
        self::assertSame(MembershipStatus::Pending, $n->subscribers->membership($subscriber->id, $list->id)?->status);

        self::assertSame(SubscribeOutcome::Subscribed, $subscriptions->subscribe($n->list('events', false), 'ada@example.com', Newsletter::consent()), 'A single opt-in asks nothing of the throttle.');
        self::assertCount(2, $throttle->asked);
    }

    public function testTheWithdrawalFromAListThatIsGoneIsProvedWithoutItsName(): void
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $this->newsletter->subscribers->saveMembership(new Membership($id, 'gone', MembershipStatus::Active, $this->newsletter->clock->now()));

        self::assertTrue($this->newsletter->subscriptions->leave($id, 'gone'));
        $proof = array_last($this->newsletter->consents->history(Site::default(), 'ada@example.com'));
        self::assertSame(['gone', ConsentAct::Withdrawn, null], [$proof?->listId, $proof?->act, $proof?->listName]);
    }

    public function testTwoListsAskedForInARowEachSendTheirConfirmation(): void
    {
        $storage = new InMemoryStorage();
        $open = new RateLimiterFactory(['id' => 'open', 'policy' => 'no_limit'], $storage);
        $resend = new RateLimiterFactory(['id' => 'resend', 'policy' => 'token_bucket', 'limit' => 1, 'rate' => ['interval' => '5 minutes', 'amount' => 1]], $storage);
        $n = $this->newsletter;
        $subscriptions = new Subscriptions($n->lists, $n->subscribers, $n->suppressions, $n->deliveries, $n->engagement, $n->consents, new EmailValidator(), $n->bus, $n->events, $n->clock, new SubscriptionRateLimiter($open, $open, $resend, Newsletter::KEY));
        $news = $n->list();
        $events = $n->list('events');

        self::assertSame(SubscribeOutcome::ConfirmationSent, $subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscribeOutcome::ConfirmationSent, $subscriptions->subscribe($events, 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscribeOutcome::ConfirmationDelayed, $subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent()));

        $id = $this->subscriber('ada@example.com')->id;
        self::assertEquals([new SendConfirmation($id, $news->id), new SendConfirmation($id, $events->id)], $n->bus->messages(SendConfirmation::class));
    }

    public function testASingleOptInSubscribesAtOnce(): void
    {
        $list = $this->newsletter->list('news', false);

        self::assertSame(SubscribeOutcome::Subscribed, $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
        self::assertSame([], $this->newsletter->bus->messages(SendConfirmation::class));
        self::assertSame([AudienceEventType::Subscribed, AudienceEventType::Confirmed], $this->types());

        $other = $this->newsletter->list('events', true);
        self::assertSame(SubscribeOutcome::ConfirmationSent, $this->newsletter->subscriptions->subscribe($other, 'ada@example.com', Newsletter::consent(), 'u', true));
        self::assertSame('u', $this->subscriber('ada@example.com')->externalId);
        self::assertSame([AudienceEventType::Subscribed, AudienceEventType::Confirmed, AudienceEventType::Subscribed], $this->types());
    }

    /**
     * Whoever types the address of a subscriber on a form does not put them back on a list they left.
     */
    public function testAnActiveSubscriberConfirmsADoubleOptInListToo(): void
    {
        $n = $this->newsletter;
        $news = $n->list('news', false);
        $weekly = $n->list('weekly');
        $n->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $n->subscriptions->join($id, $weekly, Newsletter::consent());
        $n->subscriptions->leave($id, $weekly->id);

        $given = $this->given($weekly->id);

        self::assertSame(SubscribeOutcome::ConfirmationSent, $n->subscriptions->subscribe($weekly, 'ada@example.com', Newsletter::consent()));

        self::assertSame([SubscriberStatus::Active, MembershipStatus::Active, MembershipStatus::Pending], [$this->subscriber('ada@example.com')->status, $n->subscribers->membership($id, $news->id)?->status, $n->subscribers->membership($id, $weekly->id)?->status]);
        self::assertEquals([new SendConfirmation($id, $weekly->id)], $n->bus->messages(SendConfirmation::class));
        self::assertSame($given, $this->given($weekly->id), 'Nobody agreed to the list yet.');

        self::assertTrue($n->subscriptions->confirm($id, $weekly->id));
        self::assertSame(MembershipStatus::Active, $n->subscribers->membership($id, $weekly->id)?->status);
        self::assertSame($given + 1, $this->given($weekly->id));
        self::assertSame(SubscribeOutcome::AlreadySubscribed, $n->subscriptions->subscribe($weekly, 'ada@example.com', Newsletter::consent()));
    }

    public function testAListNeverConfirmedDoesNotKeepSubscribedWhoLeftTheOthers(): void
    {
        $news = $this->newsletter->list('news', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('weekly'), 'ada@example.com', Newsletter::consent());

        self::assertTrue($this->newsletter->subscriptions->leave($this->subscriber('ada@example.com')->id, $news->id));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);
    }

    public function testASubscriberWhoConfirmedNothingYetLeavesOneListAndStillWaitsForTheOther(): void
    {
        $news = $this->newsletter->list('news');
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('weekly'), 'ada@example.com', Newsletter::consent());

        self::assertTrue($this->newsletter->subscriptions->leave($this->subscriber('ada@example.com')->id, $news->id));
        self::assertSame(SubscriberStatus::Pending, $this->subscriber('ada@example.com')->status);
        self::assertTrue($this->newsletter->subscriptions->leave($this->subscriber('ada@example.com')->id, 'list-weekly-default'));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);
    }

    public function testASubscriberWhoLeftSubscribesAgainWithAConfirmation(): void
    {
        $list = $this->newsletter->list('news', false);
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $this->newsletter->subscriptions->leave($id);

        $double = $this->newsletter->list('weekly');
        self::assertSame(SubscribeOutcome::ConfirmationSent, $this->newsletter->subscriptions->subscribe($double, 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscriberStatus::Pending, $this->subscriber('ada@example.com')->status);
        self::assertSame(SubscribeOutcome::Subscribed, $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
    }

    public function testAPausedSubscriberStaysPausedWhenJoiningAList(): void
    {
        $list = $this->newsletter->list('news', false);
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $this->newsletter->subscriptions->pause($id, $this->newsletter->clock->now()->modify('+1 week'));

        self::assertSame(SubscribeOutcome::Subscribed, $this->newsletter->subscriptions->subscribe($this->newsletter->list('events', false), 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscriberStatus::Paused, $this->subscriber('ada@example.com')->status);
        self::assertSame(SubscribeOutcome::ConfirmationSent, $this->newsletter->subscriptions->subscribe($this->newsletter->list('weekly'), 'ada@example.com', Newsletter::consent()));
        self::assertSame(SubscriberStatus::Paused, $this->subscriber('ada@example.com')->status);
    }

    public function testASuppressedAddressIsSentNothing(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->suppressions->suppress(Site::default(), 'bounced@example.com', SuppressionReason::Bounced);
        self::assertSame(SubscribeOutcome::Suppressed, $this->newsletter->subscriptions->subscribe($list, 'Bounced@example.com', Newsletter::consent()));

        $subscriber = new Subscriber('s', Site::default(), 'complained@example.com', null, SubscriberStatus::Complained, $this->newsletter->clock->now());
        $this->newsletter->subscribers->save($subscriber);
        self::assertSame(SubscribeOutcome::Suppressed, $this->newsletter->subscriptions->subscribe($list, 'complained@example.com', Newsletter::consent()));
        self::assertSame([], $this->newsletter->bus->envelopes);
        self::assertSame([], $this->newsletter->events->events);
        self::assertFalse($this->newsletter->subscriptions->confirm('s', $list->id));
    }

    public function testARefusedAddressIsNotKept(): void
    {
        try {
            $this->newsletter->subscriptions->subscribe($this->newsletter->list(), 'ada@example.notatld', Newsletter::consent());
            self::fail('Expected a refusal.');
        } catch (SubscriptionRefused $subscriptionRefused) {
            self::assertSame([Problem::UnknownTopLevelDomain], $subscriptionRefused->problems);
        }

        try {
            $this->newsletter->subscriptions->subscribe($this->newsletter->list(), 'not an address', Newsletter::consent());
            self::fail('Expected a refusal.');
        } catch (SubscriptionRefused $subscriptionRefused) {
            self::assertSame([Problem::Syntax], $subscriptionRefused->problems);
            self::assertSame('The address is refused: syntax.', $subscriptionRefused->getMessage());
        }

        self::assertNull($this->newsletter->subscribers->byEmail(Site::default(), 'not an address'));
    }

    public function testLeavingOneListThenTheLast(): void
    {
        $news = $this->newsletter->list('news', false);
        $events = $this->newsletter->list('events', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $this->newsletter->subscriptions->subscribe($events, 'ada@example.com', Newsletter::consent());

        $id = $this->subscriber('ada@example.com')->id;

        self::assertTrue($this->newsletter->subscriptions->leave($id, $news->id, UnsubscribeReason::TooFrequent));
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
        self::assertFalse($this->newsletter->subscriptions->leave($id, $news->id));
        self::assertTrue($this->newsletter->subscriptions->leave($id, $events->id));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);
        self::assertFalse($this->newsletter->subscriptions->leave($id));
        self::assertSame(['too_frequent' => 1], $this->newsletter->engagement->unsubscribeReasons(Site::default(), $this->newsletter->clock->now()));
        self::assertSame(AudienceEventType::Unsubscribed, end($this->newsletter->events->events) instanceof AudienceChanged ? end($this->newsletter->events->events)->type : null);
    }

    public function testLeavingEverything(): void
    {
        $news = $this->newsletter->list('news', false);
        $this->newsletter->list('events', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());

        $id = $this->subscriber('ada@example.com')->id;

        self::assertTrue($this->newsletter->subscriptions->leave($id, null, UnsubscribeReason::Other));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);
        self::assertSame(MembershipStatus::Unsubscribed, $this->newsletter->subscribers->membership($id, $news->id)?->status);
    }

    public function testJoiningAnotherList(): void
    {
        $news = $this->newsletter->list('news', false);
        $events = $this->newsletter->list('events');
        $elsewhere = $this->newsletter->list('news', false, 'shop');
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;

        self::assertTrue($this->newsletter->subscriptions->join($id, $events, Newsletter::consent()));
        self::assertFalse($this->newsletter->subscriptions->join($id, $events, Newsletter::consent()));
        self::assertFalse($this->newsletter->subscriptions->join($id, $elsewhere, Newsletter::consent()));
        self::assertSame(MembershipStatus::Active, $this->newsletter->subscribers->membership($id, $events->id)?->status);

        $this->newsletter->subscriptions->leave($id);
        self::assertFalse($this->newsletter->subscriptions->join($id, $news, Newsletter::consent()));
    }

    public function testPausingAndResuming(): void
    {
        $news = $this->newsletter->list('news', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $this->newsletter->events->events = [];

        $this->newsletter->subscriptions->pause($id, $this->newsletter->clock->now()->modify('+4 weeks'));
        self::assertSame(SubscriberStatus::Paused, $this->subscriber('ada@example.com')->status);
        $this->newsletter->subscriptions->resume($id);
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
        $this->newsletter->subscriptions->resume($id);
        self::assertSame([AudienceEventType::Paused, AudienceEventType::Resumed], $this->types());
    }

    public function testForgettingASubscriber(): void
    {
        $news = $this->newsletter->list('news', false);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        $subscriber = $this->subscriber('ada@example.com');
        $this->newsletter->deliveries->create(new Delivery('d1', $subscriber->id, null, 't', $this->newsletter->clock->now()));
        $this->newsletter->engagement->recordRecipientClick('c', 0, $subscriber->id, $this->newsletter->clock->now());

        $this->newsletter->subscriptions->forget($subscriber);

        self::assertNull($this->newsletter->subscribers->get($subscriber->id));
        self::assertSame([], $this->newsletter->subscribers->memberships($subscriber->id));
        self::assertNull($this->newsletter->deliveries->get('d1'));
        self::assertSame([], $this->newsletter->engagement->recipientClicks($subscriber->id));
        self::assertFalse($this->newsletter->suppressions->isSuppressed(Site::default(), 'ada@example.com'));
        self::assertSame(AudienceEventType::Erased, end($this->newsletter->events->events) instanceof AudienceChanged ? end($this->newsletter->events->events)->type : null);

        $bounced = new Subscriber('b', Site::default(), 'gone@example.com', null, SubscriberStatus::Bounced, $this->newsletter->clock->now());
        $this->newsletter->subscriptions->forget($bounced);
        self::assertTrue($this->newsletter->suppressions->isSuppressed(Site::default(), 'gone@example.com'));
    }

    public function testASubscriptionNobodyConfirmsIsDeletedWithItsAddress(): void
    {
        $n = $this->newsletter;
        $list = $n->list();
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $asked = $n->clock->now();

        self::assertSame(0, $n->subscriptions->expireUnconfirmed($asked, 10), 'At the very second of the limit, it stays.');
        self::assertSame(1, $n->subscriptions->expireUnconfirmed($asked->add(new DateInterval('PT1S')), 10));
        self::assertNull($n->subscribers->byEmail(Site::default(), 'ada@example.com'));
        self::assertSame([], $n->connection->fetchFirstColumn('SELECT list_id FROM phil_newsletter_membership'));
        self::assertSame([[ConsentAct::Requested, ConsentSource::Application], [ConsentAct::Withdrawn, ConsentSource::Expiry]], $this->proof('ada@example.com'));
        self::assertSame([AudienceEventType::Subscribed, AudienceEventType::Erased], $this->types());
    }

    public function testASubscriptionAskedAgainWaitsAgain(): void
    {
        $n = $this->newsletter;
        $list = $n->list();
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $before = $n->clock->now()->add(new DateInterval('PT1S'));
        $n->clock->sleep(60);
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        self::assertSame(0, $n->subscriptions->expireUnconfirmed($before, 10));

        // Its confirmation left late: the link must work for as long as it says.
        $n->subscribers->markConfirmationSent($this->subscriber('ada@example.com')->id, $list->id, $n->clock->now()->modify('+1 day'));
        self::assertSame(0, $n->subscriptions->expireUnconfirmed($before->modify('+1 day'), 10));
        self::assertSame(1, $n->subscriptions->expireUnconfirmed($before->modify('+2 days'), 10));
    }

    public function testOnlyTheUnconfirmedSubscriptionOfAnActiveSubscriberIsDeleted(): void
    {
        $n = $this->newsletter;
        $n->subscriptions->subscribe($n->list('events', false), 'ada@example.com', Newsletter::consent());
        $n->subscriptions->subscribe($n->list(), 'ada@example.com', Newsletter::consent());
        $n->clock->sleep(1);

        self::assertSame(1, $n->subscriptions->expireUnconfirmed($n->clock->now(), 10));
        $ada = $this->subscriber('ada@example.com');
        self::assertSame(['list-events-default'], array_map(static fn (Membership $membership): string => $membership->listId, $n->subscribers->memberships($ada->id)));
    }

    public function testAnActiveSubscriberWithNoOtherListIsNotForgotten(): void
    {
        $n = $this->newsletter;
        $list = $n->list();
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->subscriber('ada@example.com');
        // What a confirmation has written so far, a moment before it saves the membership.
        $ada->activate($n->clock->now());

        $n->subscribers->save($ada);
        $n->clock->sleep(1);
        $n->subscriptions->subscribe($list, 'bob@example.com', Newsletter::consent());
        $n->clock->sleep(1);

        self::assertSame(2, $n->subscriptions->expireUnconfirmed($n->clock->now(), 10));
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
        self::assertNull($n->subscribers->byEmail(Site::default(), 'bob@example.com'), 'The ones after are deleted all the same.');
    }

    public function testWhoLeftThenAskedWithoutConfirmingIsUnsubscribedAgain(): void
    {
        $n = $this->newsletter;
        $events = $n->list('events', false);
        $n->subscriptions->subscribe($events, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $n->subscriptions->leave($id);
        $n->subscriptions->subscribe($n->list(), 'ada@example.com', Newsletter::consent());
        $n->clock->sleep(1);
        $n->subscriptions->subscribe($n->list('shop'), 'ada@example.com', Newsletter::consent());

        self::assertSame(1, $n->subscriptions->expireUnconfirmed($n->clock->now(), 10));
        self::assertSame(SubscriberStatus::Pending, $this->subscriber('ada@example.com')->status, 'The other list still waits.');

        self::assertSame(1, $n->subscriptions->expireUnconfirmed($n->clock->now()->add(new DateInterval('PT1S')), 10));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);
        self::assertNotContains(AudienceEventType::Erased, $this->types());
    }

    public function testARefusedSubscriptionIsDeletedAndASuppressedAddressStaysSo(): void
    {
        $n = $this->newsletter;
        $list = $n->list();

        foreach (['ada@example.com', 'bob@example.com'] as $email) {
            $n->subscriptions->subscribe($list, $email, Newsletter::consent());
        }

        $membership = $n->subscribers->membership($this->subscriber('ada@example.com')->id, $list->id);
        self::assertInstanceOf(Membership::class, $membership);
        $membership->refuse($n->clock->now());
        $n->subscribers->saveRefused($membership);
        $bob = $this->subscriber('bob@example.com');
        $bob->bounced();

        $n->subscribers->saveSuppressed($bob);
        $n->clock->sleep(1);

        self::assertSame(1, $n->subscriptions->expireUnconfirmed($n->clock->now(), 1), 'No more than the limit.');
        self::assertSame(1, $n->subscriptions->expireUnconfirmed($n->clock->now(), 10));
        self::assertSame([], $n->connection->fetchFirstColumn('SELECT id FROM phil_newsletter_subscriber'));
        self::assertFalse($n->suppressions->isSuppressed(Site::default(), 'ada@example.com'));
        self::assertTrue($n->suppressions->isSuppressed(Site::default(), 'bob@example.com'));
    }

    public function testAnEndedSubscriptionIsDeletedWithItsAddressAndItsProofStays(): void
    {
        $n = $this->newsletter;
        $n->subscriptions->subscribe($n->list('news', false), 'ada@example.com', Newsletter::consent());

        $ada = $this->subscriber('ada@example.com');
        $n->deliveries->create(new Delivery('d1', $ada->id, null, 't', $n->clock->now()));
        $n->clock->sleep(60);
        $n->subscriptions->leave($ada->id);

        $left = $n->clock->now();

        self::assertSame(0, $n->subscriptions->deleteEnded($left, 10), 'At the very second of the limit, it stays.');
        self::assertSame(1, $n->subscriptions->deleteEnded($left->add(new DateInterval('PT1S')), 10));
        self::assertNull($n->subscribers->get($ada->id));
        self::assertSame([], $n->subscribers->memberships($ada->id));
        self::assertNull($n->deliveries->get('d1'));
        self::assertSame([[ConsentAct::Given, ConsentSource::Application], [ConsentAct::Withdrawn, ConsentSource::Unsubscribe]], $this->proof('ada@example.com'));
        self::assertSame([AudienceEventType::Subscribed, AudienceEventType::Confirmed, AudienceEventType::Unsubscribed, AudienceEventType::Erased], $this->types());
    }

    public function testTheEndOfOneListLeavesTheOthersAndTheirSubscriber(): void
    {
        $n = $this->newsletter;
        $news = $n->list('news', false);
        $events = $n->list('events', false);

        foreach (['ada@example.com', 'bob@example.com', 'eve@example.com'] as $email) {
            $n->subscriptions->subscribe($news, $email, Newsletter::consent());
            $n->subscriptions->subscribe($events, $email, Newsletter::consent());
            $n->clock->sleep(1);
            $n->subscriptions->leave($this->subscriber($email)->id, $news->id);
        }

        // Bob asks for another list after leaving both, and Eve pauses what she keeps.
        $n->subscriptions->leave($this->subscriber('bob@example.com')->id, $events->id);
        $n->subscriptions->subscribe($n->list('shop'), 'bob@example.com', Newsletter::consent());
        $n->subscriptions->pause($this->subscriber('eve@example.com')->id, $n->clock->now()->modify('+4 weeks'));
        $n->clock->sleep(1);

        self::assertSame(1, $n->subscriptions->deleteEnded($n->clock->now(), 1), 'No more than the limit.');
        self::assertSame(3, $n->subscriptions->deleteEnded($n->clock->now(), 10));

        $left = [];

        foreach (['ada@example.com', 'bob@example.com', 'eve@example.com'] as $email) {
            $subscriber = $this->subscriber($email);
            $left[$subscriber->status->value] = array_map(static fn (Membership $membership): string => $membership->listId, $n->subscribers->memberships($subscriber->id));
        }

        self::assertSame(['active' => ['list-events-default'], 'pending' => ['list-shop-default'], 'paused' => ['list-events-default']], $left);
    }

    public function testAnActiveSubscriberIsNotForgottenWithTheirLastEndedSubscription(): void
    {
        $n = $this->newsletter;
        $n->subscriptions->subscribe($n->list('news', false), 'ada@example.com', Newsletter::consent());

        $ada = $this->subscriber('ada@example.com');
        $n->subscriptions->leave($ada->id);
        // What a new subscription has written so far, a moment before it saves the membership.
        $ada->activate($n->clock->now());
        $n->subscribers->save($ada);
        $n->clock->sleep(1);

        self::assertSame(1, $n->subscriptions->deleteEnded($n->clock->now(), 10));
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
    }

    public function testAnAddressThatComplainedStaysSuppressedOnceItsSubscriptionIsDeleted(): void
    {
        $n = $this->newsletter;
        $n->subscriptions->subscribe($n->list('news', false), 'ada@example.com', Newsletter::consent());

        $ada = $this->subscriber('ada@example.com');
        $n->subscriptions->leave($ada->id);
        $ada->complained();
        $n->subscribers->saveSuppressed($ada);
        $n->clock->sleep(1);

        self::assertSame(1, $n->subscriptions->deleteEnded($n->clock->now(), 10));
        self::assertNull($n->subscribers->get($ada->id));
        self::assertTrue($n->suppressions->isSuppressed(Site::default(), 'ada@example.com'));
    }

    public function testWhatIsNotThere(): void
    {
        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIsOrContains('No subscriber "nobody".');

        $this->newsletter->subscriptions->leave('nobody');
    }

    public function testFindingAList(): void
    {
        $list = $this->newsletter->list();
        self::assertEquals($list, $this->newsletter->subscriptions->list($list->id));

        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIsOrContains('No list "none".');
        $this->newsletter->subscriptions->list('none');
    }

    public function testNobodySubscribesToAListOfASiteWithoutABaseAddress(): void
    {
        $n = $this->newsletter;
        $subscriptions = new Subscriptions($n->lists, $n->subscribers, $n->suppressions, $n->deliveries, $n->engagement, $n->consents, new EmailValidator(), $n->bus, $n->events, $n->clock, urls: $n->urls());
        $list = $n->list(site: 'shop');

        try {
            $subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
            self::fail('The subscription should be refused.');
        } catch (SiteWithoutBaseUrl) {
        }

        self::assertNull($n->subscribers->byEmail($list->site, 'ada@example.com'));
        self::assertSame([], $n->bus->envelopes);
    }

    /**
     * Whoever types someone's address on a form, signed in as themselves, may then read and erase what the external id
     * names: the id waits until the owner of the address answers that request.
     */
    public function testAnExternalIdIsNotLinkedToAnAddressNobodyVerified(): void
    {
        $n = $this->newsletter;
        $news = $n->list('news', false);
        $n->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());

        self::assertSame(SubscribeOutcome::AlreadySubscribed, $n->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent(), 'mallory'));
        self::assertSame(SubscribeOutcome::Subscribed, $n->subscriptions->subscribe($n->list('events', false), 'ada@example.com', Newsletter::consent(), 'mallory'));
        self::assertSame(SubscribeOutcome::ConfirmationSent, $n->subscriptions->subscribe($n->list('weekly'), 'ada@example.com', Newsletter::consent(), 'mallory'));
        self::assertSame(SubscribeOutcome::Subscribed, $n->subscriptions->subscribe($news, 'bob@example.com', Newsletter::consent(), 'mallory'));

        self::assertSame([], $n->subscribers->withExternalId('mallory'));
    }

    /**
     * Each confirmation of a list opens the same link: the person who follows it may answer their own request.
     *
     * @param list<?string> $asked the external ids of the requests, in order
     */
    #[DataProvider('requests')]
    public function testAConfirmationLinksTheExternalIdOnlyWhenEveryRequestGaveIt(array $asked, ?string $linked): void
    {
        $n = $this->newsletter;
        $list = $n->list();

        foreach ($asked as $externalId) {
            $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), $externalId);
        }

        $id = $this->subscriber('ada@example.com')->id;
        self::assertSame($linked, $n->subscribers->membership($id, $list->id)?->pendingExternalId);
        self::assertTrue($n->subscriptions->confirm($id, $list->id));

        self::assertSame($linked, $this->subscriber('ada@example.com')->externalId);
        self::assertNull($n->subscribers->membership($id, $list->id)?->pendingExternalId);
    }

    /**
     * @return iterable<string, array{list<?string>, ?string}>
     */
    public static function requests(): iterable
    {
        yield 'one request' => [['u1'], 'u1'];
        yield 'the same request twice' => [['u1', 'u1'], 'u1'];
        yield 'after an anonymous one' => [[null, 'u1'], null];
        yield 'before an anonymous one' => [['u1', null], null];
        yield 'of two members' => [['u1', 'u2'], null];
        yield 'insisting' => [[null, 'u1', 'u1'], null];
    }

    public function testASubscriberWhoLeftConfirmsWithANewExternalId(): void
    {
        $n = $this->newsletter;
        $list = $n->list();
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $id = $this->subscriber('ada@example.com')->id;
        $n->subscriptions->confirm($id, $list->id);
        $n->subscriptions->leave($id);

        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), 'u1');
        self::assertSame('u1', $n->subscribers->membership($id, $list->id)?->pendingExternalId);
        $n->subscriptions->leave($id);
        self::assertNull($n->subscribers->membership($id, $list->id)->pendingExternalId);

        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), 'u1');
        $n->subscriptions->confirm($id, $list->id);
        self::assertSame('u1', $this->subscriber('ada@example.com')->externalId);

        $other = $n->list('weekly');
        $n->subscriptions->subscribe($other, 'ada@example.com', Newsletter::consent(), 'u2');
        self::assertNull($n->subscribers->membership($id, $other->id)?->pendingExternalId, 'Nothing waits for a subscriber who has an id.');
        $n->subscriptions->confirm($id, $other->id);
        self::assertSame('u1', $this->subscriber('ada@example.com')->externalId);
    }

    /**
     * Without the link, the export of the person is empty and their erasure reported without being done.
     */
    public function testAVerifiedAddressLinksTheExternalIdWhateverTheOutcome(): void
    {
        $n = $this->newsletter;
        $list = $n->list('news', false);

        foreach (['ada', 'bob', 'eve'] as $name) {
            $n->subscriptions->subscribe($list, $name.'@example.com', Newsletter::consent());
        }

        $bob = $this->subscriber('bob@example.com');
        $bob->bounced();

        $n->subscribers->save($bob);
        $n->suppressions->suppress(Site::default(), 'eve@example.com', SuppressionReason::Bounced);

        self::assertSame(SubscribeOutcome::AlreadySubscribed, $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), 'u-ada', true));
        self::assertSame(SubscribeOutcome::Suppressed, $n->subscriptions->subscribe($list, 'bob@example.com', Newsletter::consent(), 'u-bob', true));
        self::assertSame(SubscribeOutcome::Suppressed, $n->subscriptions->subscribe($list, 'eve@example.com', Newsletter::consent(), 'u-eve', true));
        self::assertSame(SubscribeOutcome::Subscribed, $n->subscriptions->subscribe($list, 'new@example.com', Newsletter::consent(), 'u-new', true));
        self::assertSame(SubscribeOutcome::AlreadySubscribed, $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), 'other', true));

        foreach (['ada', 'bob', 'eve', 'new'] as $name) {
            self::assertSame('u-'.$name, $this->subscriber($name.'@example.com')->externalId);
        }
    }

    /**
     * The suppression outlives the subscriber: it keeps why.
     */
    #[TestWith([SubscriberStatus::Bounced, SuppressionReason::Bounced])]
    #[TestWith([SubscriberStatus::Complained, SuppressionReason::Complained])]
    public function testForgettingASuppressedSubscriberKeepsTheReason(SubscriberStatus $status, SuppressionReason $reason): void
    {
        $now = $this->newsletter->clock->now();
        $subscriber = Subscriber::restore('s1', Site::default(), 'ada@example.com', null, $status, $now, $now, null, 0);
        $this->newsletter->subscribers->save($subscriber);

        $this->newsletter->subscriptions->forget($subscriber);

        self::assertSame($reason, $this->newsletter->suppressions->reason(Site::default(), 'ada@example.com'));
    }

    public function testAnExternalIdIsCheckedBeforeAnythingIsKept(): void
    {
        $list = $this->newsletter->list('news', false);

        try {
            $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent(), '');
            self::fail('Expected a refusal.');
        } catch (InvalidNewsletterValue $invalidNewsletterValue) {
            self::assertSame('An external id is 1 to 191 bytes, without control characters.', $invalidNewsletterValue->getMessage());
        }

        self::assertNull($this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com'));
    }

    /**
     * How many times the consent to a list was proven.
     */
    private function given(string $list): int
    {
        return \count(array_filter($this->newsletter->consents->history(Site::default(), 'ada@example.com'), static fn (ConsentRecord $consent): bool => $consent->listId === $list && ConsentAct::Given === $consent->act));
    }

    /**
     * @return list<array{ConsentAct, ConsentSource}>
     */
    private function proof(string $email): array
    {
        return array_map(static fn (ConsentRecord $record): array => [$record->act, $record->evidence->source], $this->newsletter->consents->history(Site::default(), $email));
    }

    private function subscriber(string $email): Subscriber
    {
        $subscriber = $this->newsletter->subscribers->byEmail(Site::default(), $email);
        self::assertInstanceOf(Subscriber::class, $subscriber);

        return $subscriber;
    }

    /**
     * @return list<AudienceEventType>
     */
    private function types(): array
    {
        return array_map(static fn (object $event): AudienceEventType => $event instanceof AudienceChanged ? $event->type : AudienceEventType::Erased, $this->newsletter->events->events);
    }
}
