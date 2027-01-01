<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Event\AudienceChanged;
use Phil\NewsletterBundle\Application\Handler\PurgeExpiredHandler;
use Phil\NewsletterBundle\Application\Handler\SendDeliveryHandler;
use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Application\Message\PurgeExpired;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\Retention;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Application\Sending\SenderProfile;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\Sending\StayMessage;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Application\Tracking\ClickTracker;
use Phil\NewsletterBundle\Domain\Enum\AudienceEventType;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Console\PurgeCommand;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\ScriptedThrottle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Who has done nothing for eighteen months is asked once to stay, then leaves their lists thirty days after the message.
 */
#[CoversClass(Inactivity::class)]
#[CoversClass(StayMessage::class)]
#[CoversClass(SendDeliveryHandler::class)]
#[CoversClass(PurgeExpiredHandler::class)]
#[CoversClass(PurgeCommand::class)]
#[CoversClass(Subscriptions::class)]
final class InactivityTest extends TestCase
{
    private Newsletter $newsletter;

    private ScriptedThrottle $throttle;

    private MailingList $news;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->throttle = new ScriptedThrottle();
        $this->news = $this->newsletter->list('news', false, profile: 'news');
    }

    public function testWhoDidNothingForEighteenMonthsIsAskedOnceThenUnsubscribed(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $n->subscriptions->subscribe($n->list('events', false, profile: 'events'), 'ada@example.com', Newsletter::consent());

        $n->clock->modify('+18 months');
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10), 'At the very second of the limit, they are left alone.');
        $n->clock->sleep(1);
        self::assertSame(['ended' => 0, 'asked' => 1], $this->inactivity()->review(10));
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10), 'The message is queued already.');
        $this->sendQueued();
        $asked = $n->clock->now();

        self::assertCount(1, $n->mailer->sent);
        $email = $n->mailer->sent[0];
        $text = (string) $email->getTextBody();
        self::assertSame('Do you want to stay?', $email->getSubject());
        self::assertSame('events@example.org', $email->getFrom()[0]->getAddress(), 'The profile of their first list, not the default one.');
        self::assertStringContainsString('You receive The events, The news,', $text);
        self::assertStringContainsString('Without an answer before '.$asked->modify('+30 days')->format('Y-m-d').',', $text);
        self::assertSame(1, substr_count($text, 'Example Inc.'));
        self::assertTrue($email->getHeaders()->has('List-Unsubscribe'));
        self::assertSame(1, preg_match('#https://example\.com/newsletter/stay/([A-Za-z0-9_.-]+)"#', (string) $email->getHtmlBody(), $link));
        self::assertSame([$ada, null], [$n->links->verify($link[1], LinkPurpose::Stay)->subject, $n->links->verify($link[1], LinkPurpose::Stay)->expiresAt]);

        $n->clock->modify('+30 days');
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10), 'They have thirty whole days.');
        $n->clock->sleep(1);
        self::assertSame(['ended' => 1, 'asked' => 0], $this->inactivity()->review(10));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->get($ada)->status);
        self::assertSame([MembershipStatus::Unsubscribed, MembershipStatus::Unsubscribed], [$n->subscribers->membership($ada, 'list-news-default')?->status, $n->subscribers->membership($ada, 'list-events-default')?->status]);
        self::assertSame([ConsentSource::Inactivity, ConsentSource::Inactivity], $this->sources('ada@example.com', ConsentAct::Withdrawn));
        self::assertSame(['list-events-default', 'list-news-default'], $this->unsubscribed());

        $n->clock->modify('+3 years');
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10));
        self::assertCount(1, $n->mailer->sent);
    }

    public function testWhoStaysIsLeftAloneForAnotherEighteenMonths(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $this->ask();
        $n->clock->modify('+29 days');

        self::assertTrue($n->subscriptions->stay($ada, new ConsentEvidence(ConsentSource::Renewal, 'Keep receiving The news.')));
        self::assertNull($this->get($ada)->stayAskedAt);
        self::assertSame([ConsentSource::Application, ConsentSource::Renewal], $this->sources('ada@example.com', ConsentAct::Given));

        $n->clock->modify('+18 months');
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10));
        $n->clock->sleep(1);
        self::assertSame(['ended' => 0, 'asked' => 1], $this->inactivity()->review(10));
    }

    public function testWhoHasNoListLeftDoesNotStay(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $n->subscriptions->leave($ada);
        $bob = $this->subscribe('bob@example.com');
        $bounced = $this->get($bob);
        $bounced->bounced();

        $n->subscribers->saveSuppressed($bounced);
        $renewal = new ConsentEvidence(ConsentSource::Renewal, 'Keep receiving The news.');

        self::assertFalse($n->subscriptions->stay($ada, $renewal));
        self::assertFalse($n->subscriptions->stay($bob, $renewal));
        self::assertSame([ConsentSource::Application], $this->sources('ada@example.com', ConsentAct::Given));
        $this->expectException(InvalidNewsletterValue::class);
        $n->subscriptions->stay($ada, new ConsentEvidence(ConsentSource::Renewal));
    }

    public function testEveryActionOfThePersonCountsAndNoneOfAnAutomation(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $events = $n->list('events', false);
        $double = $n->list('double');
        $automation = new ConsentEvidence(ConsentSource::Automation);
        $acted = function (callable $action) use ($n, $ada): bool {
            $n->clock->sleep(60);
            $n->subscribers->markAskedToStay($ada, $n->clock->now());
            $action();
            $subscriber = $this->get($ada);

            return $subscriber->actedAt?->getTimestamp() === $n->clock->now()->getTimestamp() && !$subscriber->stayAskedAt instanceof DateTimeImmutable;
        };

        self::assertSame($n->clock->now()->getTimestamp(), $this->get($ada)->actedAt?->getTimestamp(), 'The subscription itself.');
        self::assertFalse($acted(static fn (): bool => $n->subscriptions->join($ada, $events, $automation)));
        self::assertFalse($acted(static fn (): bool => $n->subscriptions->leave($ada, $events->id, source: ConsentSource::Automation)));
        self::assertFalse($acted(static fn (): mixed => $n->subscriptions->subscribe($double, 'ada@example.com', Newsletter::consent())), 'Anyone may type the address.');
        self::assertTrue($acted(static fn (): bool => $n->subscriptions->confirm($ada, $double->id)));
        self::assertTrue($acted(static fn (): bool => $n->subscriptions->join($ada, $events, Newsletter::consent())));
        self::assertTrue($acted(static fn (): bool => $n->subscriptions->leave($ada, $events->id)));
        self::assertTrue($acted(static fn () => $n->subscriptions->pause($ada, $n->clock->now()->modify('+1 week'))));
        self::assertTrue($acted(static fn () => $n->subscriptions->resume($ada)));
        self::assertTrue($acted(static fn () => $n->subscriptions->recordAction($ada)));
    }

    public function testAnAnswerWhileTheMessageWaitsStopsItAndASecondMessageIsNotSent(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $bob = $this->subscribe('bob@example.com');
        $n->clock->modify('+18 months +1 second');
        $this->inactivity()->review(10);
        $n->subscriptions->recordAction($ada);
        $n->subscribers->markAskedToStay($bob, $n->clock->now());
        $this->sendQueued();

        self::assertSame([], $n->mailer->sent);
        self::assertSame([DeliveryStatus::Skipped, DeliveryStatus::Skipped], [$n->deliveries->ofSubscriber($ada)[0]->status, $n->deliveries->ofSubscriber($bob)[0]->status]);
        self::assertNull($this->get($ada)->stayAskedAt);
    }

    public function testTheDelayRunsFromTheMessageThatLeftAndOneThatNeverDoesIsQueuedAgain(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $n->clock->modify('+18 months +1 second');
        $this->inactivity()->review(10);
        $n->bus->envelopes = [];
        $queued = $n->clock->now();

        $n->clock->modify('+30 days');
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10));
        $n->clock->sleep(1);
        self::assertSame(['ended' => 0, 'asked' => 1], $this->inactivity()->review(10), 'Nobody leaves without the message.');
        self::assertCount(2, $n->deliveries->ofSubscriber($ada));
        self::assertNotEquals($queued, $n->clock->now());
        $this->sendQueued();
        self::assertSame($n->clock->now()->getTimestamp(), $this->get($ada)->stayAskedAt?->getTimestamp());
    }

    public function testWhoAnswersJustBeforeTheEndStays(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $this->ask();
        $n->clock->modify('+31 days');
        $before = $n->clock->now()->sub(new DateInterval('P30D'));

        self::assertSame([$ada], $n->subscribers->unanswered($before, 10));
        $n->subscriptions->recordAction($ada);
        self::assertFalse($n->subscribers->claimUnanswered($ada, $before));
        self::assertSame(['ended' => 0, 'asked' => 0], $this->inactivity()->review(10));
        self::assertSame(SubscriberStatus::Active, $this->get($ada)->status);
    }

    public function testAListAskedForMeanwhileStillWaitsForItsConfirmation(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $this->ask();
        $n->clock->modify('+31 days');
        $double = $n->list('double');
        $n->subscriptions->subscribe($double, 'ada@example.com', Newsletter::consent());

        self::assertSame(1, $this->inactivity()->review(10)['ended']);
        self::assertTrue($n->subscriptions->confirm($ada, $double->id));
        self::assertSame(SubscriberStatus::Active, $this->get($ada)->status);
        self::assertSame(MembershipStatus::Unsubscribed, $n->subscribers->membership($ada, $this->news->id)?->status);
    }

    public function testTheSiteWritesItsOwnMessage(): void
    {
        $n = $this->newsletter;
        $this->subscribe('ada@example.com');
        $n->templates->save(new Template('stay_subscribed', Site::default(), 'Still there, {{ site }}?', '{{ list_name }} until {{ stop_on }}: <a href="{{ stay_url }}">stay</a>, <a href="{{ unsubscribe_url }}">leave</a>', $n->clock->now()));
        $this->ask();

        $email = $n->mailer->sent[0];
        self::assertSame('Still there, default?', $email->getSubject());
        self::assertStringContainsString('The news until '.$n->clock->now()->modify('+30 days')->format('Y-m-d').': <a href="https://example.com/newsletter/stay/', (string) $email->getHtmlBody());
    }

    public function testTheTemplateOfTheApplicationMaySpreadItsSubjectOverLines(): void
    {
        $n = $this->newsletter;
        $twig = new Environment(new ArrayLoader([StayMessage::BUILT_IN => "{% block subject %}\n    Still there?\n{% endblock %}{% block html %}<p>{{ stop_on }}</p>{% endblock %}"]));
        $message = new StayMessage($n->subscriptions, $n->templates, $n->renderer(), $n->links, $n->urls(), $twig, $n->clock);

        self::assertSame('Still there?', $message->render($this->get($this->subscribe('ada@example.com')), [$this->news], [], Newsletter::identity())->subject);
    }

    public function testTheMessageOfASubscriberIsTheSameAllDayLong(): void
    {
        $id = Delivery::idForKey('stay_subscribed|ada|20600');

        self::assertSame($id, Inactivity::delivery('ada', new DateTimeImmutable('@'.(20_600 * 86_400)))->id);
        self::assertSame($id, Inactivity::delivery('ada', new DateTimeImmutable('@'.(20_601 * 86_400 - 1)))->id);
    }

    public function testATemplateOfThatNameSentByAnAutomationIsAMessageLikeAnother(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $n->templates->save(new Template('stay_subscribed', Site::default(), 'Hello', 'Hi', $n->clock->now()));
        $n->deliveries->create(new Delivery('d1', $ada, null, 'stay_subscribed', $n->clock->now()));
        $this->handler()(new SendDelivery('d1'));

        $n->templates->save(new Template('welcome', Site::default(), 'Welcome', 'Hi', $n->clock->now()));
        $n->deliveries->create(new Delivery('d2', $ada, null, 'welcome', $n->clock->now()));
        $this->handler()(new SendDelivery('d2'));

        self::assertSame(['Hello', 'Welcome'], array_map(static fn (Email $email): ?string => $email->getSubject(), $n->mailer->sent));
        self::assertNull($this->get($ada)->stayAskedAt);
    }

    public function testOnceTurnedOffTheMessagesStillQueuedAreSkipped(): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe('ada@example.com');
        $delivery = Inactivity::delivery($ada, $n->clock->now()->modify('+1 minute'));
        $n->deliveries->create($delivery);
        $n->templates->save(new Template('stay_subscribed', Site::default(), 'Still there?', 'Nothing would follow.', $n->clock->now()));
        $this->handler(false)(new SendDelivery($delivery->id));

        self::assertSame([], $n->mailer->sent);
        self::assertSame(DeliveryStatus::Skipped, $n->deliveries->get($delivery->id)?->status);
    }

    public function testTheScheduleAndTheCommandAskWhenItIsTurnedOn(): void
    {
        $n = $this->newsletter;
        $this->subscribe('ada@example.com');
        $this->subscribe('bob@example.com');
        $n->clock->modify('+18 months +1 second');
        $retention = new Retention($n->subscriptions, $n->deliveries, $n->engagement, $n->clock);

        new PurgeExpiredHandler($retention)(new PurgeExpired());
        self::assertSame(0, $this->queued());

        $display = static function (?Inactivity $inactivity) use ($retention): string {
            $application = new Application();
            $application->addCommand(new PurgeCommand($retention, $inactivity));

            $tester = new CommandTester($application->find('phil:newsletter:purge'));
            self::assertSame(0, $tester->execute(['limit' => 1]));

            return $tester->getDisplay();
        };

        self::assertStringNotContainsString('Inactive', $display(null));
        self::assertStringContainsString('Inactive: 1 asked to stay, 0 unsubscribed.', $display($this->inactivity()));
        new PurgeExpiredHandler($retention, $this->inactivity())(new PurgeExpired());
        self::assertSame(2, $this->queued(), 'One by the command, the other by the schedule.');
    }

    private function inactivity(): Inactivity
    {
        $n = $this->newsletter;

        return new Inactivity($n->subscriptions, $n->subscribers, $n->deliveries, $n->bus, $n->clock, '18 months', '30 days');
    }

    private function ask(): void
    {
        $this->newsletter->clock->modify('+18 months +1 second');
        self::assertSame(1, $this->inactivity()->review(10)['asked']);
        $this->sendQueued();
        self::assertCount(1, $this->newsletter->mailer->sent);
    }

    /**
     * @phpstan-impure
     */
    private function queued(): int
    {
        return \count($this->newsletter->bus->messages(SendDelivery::class));
    }

    private function sendQueued(): void
    {
        $messages = $this->newsletter->bus->messages(SendDelivery::class);
        $this->newsletter->bus->envelopes = [];

        foreach ($messages as $message) {
            $this->handler()($message);
        }
    }

    private function handler(bool $asks = true): SendDeliveryHandler
    {
        $n = $this->newsletter;

        return new SendDeliveryHandler(
            $n->deliveries,
            $n->subscribers,
            $n->campaigns,
            $n->lists,
            $n->templates,
            $n->suppressions,
            new SenderProfiles([
                new SenderProfile('default', 'default@example.com', identity: Newsletter::identity()),
                new SenderProfile('events', 'events@example.org', identity: Newsletter::identity()),
                new SenderProfile('news', 'news@example.org', identity: Newsletter::identity()),
            ], 'default'),
            $this->throttle,
            $n->renderer(),
            new MessageComposer(),
            new ClickTracker($n->links, $n->campaigns, $n->deliveries, $n->engagement, $n->events, $n->clock),
            $n->links,
            $n->urls(),
            $n->mailer,
            $n->bus,
            $n->clock,
            stay: $asks ? new StayMessage($n->subscriptions, $n->templates, $n->renderer(), $n->links, $n->urls(), $n->twig(), $n->clock, '30 days') : null,
        );
    }

    private function subscribe(string $email): string
    {
        $this->newsletter->subscriptions->subscribe($this->news, $email, Newsletter::consent());

        return $this->newsletter->subscribers->byEmail(Site::default(), $email)->id ?? '';
    }

    private function get(string $id): Subscriber
    {
        return $this->newsletter->subscriptions->subscriber($id);
    }

    /**
     * @return list<ConsentSource>
     */
    private function sources(string $email, ConsentAct $act): array
    {
        $records = array_filter($this->newsletter->consents->history(Site::default(), $email), static fn (ConsentRecord $record): bool => $act === $record->act);

        return array_values(array_map(static fn (ConsentRecord $record): ConsentSource => $record->evidence->source, $records));
    }

    /**
     * @return list<?string> the lists whose end was announced
     */
    private function unsubscribed(): array
    {
        $lists = [];

        foreach ($this->newsletter->events->events as $event) {
            if ($event instanceof AudienceChanged && AudienceEventType::Unsubscribed === $event->type) {
                $lists[] = $event->listId;
            }
        }

        return $lists;
    }
}
