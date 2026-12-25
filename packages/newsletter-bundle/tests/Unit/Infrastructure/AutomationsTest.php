<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Automations\Catalogue\OptionSpec;
use Phil\Automations\Catalogue\OptionType;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Definition\Options;
use Phil\Automations\Engine\ActionContext;
use Phil\Automations\Engine\Payload;
use Phil\Automations\Exception\ActionFailed;
use Phil\Automations\Run\RunId;
use Phil\NewsletterBundle\Application\Event\AudienceChanged;
use Phil\NewsletterBundle\Application\Event\LinkClicked;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Enum\AudienceEventType;
use Phil\NewsletterBundle\Domain\Enum\ConsentAct;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Automations\AudienceTrigger;
use Phil\NewsletterBundle\Infrastructure\Automations\LinkClickedTrigger;
use Phil\NewsletterBundle\Infrastructure\Automations\Lists;
use Phil\NewsletterBundle\Infrastructure\Automations\SendAction;
use Phil\NewsletterBundle\Infrastructure\Automations\SubscribeAction;
use Phil\NewsletterBundle\Infrastructure\Automations\UnsubscribeAction;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\Exception\TransportException;
use Throwable;

#[CoversClass(AudienceTrigger::class)]
#[CoversClass(LinkClickedTrigger::class)]
#[CoversClass(SubscribeAction::class)]
#[CoversClass(UnsubscribeAction::class)]
#[CoversClass(SendAction::class)]
#[CoversClass(Lists::class)]
#[CoversClass(Subscriptions::class)]
final class AutomationsTest extends TestCase
{
    private Newsletter $newsletter;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
    }

    public function testAudienceTriggersMatchTheirTypeAndList(): void
    {
        $news = $this->newsletter->list('news');
        $trigger = new AudienceTrigger(AudienceEventType::Confirmed, $this->newsletter->lists);
        $event = new AudienceChanged(AudienceEventType::Confirmed, 's1', 'default', $news->id, 'u1', new DateTimeImmutable('@1800000000'));

        self::assertSame('newsletter.confirmed', $trigger->describe()->type);
        self::assertSame('Newsletter: subscriber confirmed', $trigger->describe()->label);
        self::assertSame([AudienceChanged::class], $trigger->events());
        $match = $trigger->match($event, Options::none());
        self::assertNotNull($match);
        self::assertSame('newsletter:'.$event->id(), $match->eventKey);
        self::assertSame('s1', $match->subject);
        self::assertSame(['external_id' => 'u1', 'list' => 'news', 'site' => 'default', 'subscriber' => 's1'], $match->payload->values);
        self::assertNotNull($trigger->match($event, Options::of(['list' => 'news'])));
        self::assertNull($trigger->match($event, Options::of(['list' => 'other'])));
        self::assertNull($trigger->match(new AudienceChanged(AudienceEventType::Confirmed, 's1', 'default', null, null, new DateTimeImmutable()), Options::of(['list' => 'news'])));
        self::assertSame(['list' => null], array_intersect_key((array) $trigger->match(new AudienceChanged(AudienceEventType::Confirmed, 's1', 'default', null, null, new DateTimeImmutable()), Options::none())?->payload->values, ['list' => 1]));
        self::assertNull($trigger->match(new AudienceChanged(AudienceEventType::Paused, 's1', 'default', null, null, new DateTimeImmutable()), Options::none()));
        self::assertNull($trigger->match(new stdClass(), Options::none()));
        self::assertCount(5, AudienceTrigger::TYPES);
    }

    public function testTheLinkClickedTrigger(): void
    {
        $trigger = new LinkClickedTrigger();
        $event = new LinkClicked('c1', 2, 's1', new DateTimeImmutable('@1800000000'));

        self::assertSame('newsletter.link_clicked', $trigger->describe()->type);
        self::assertSame([LinkClicked::class], $trigger->events());
        $match = $trigger->match($event, Options::of(['campaign' => 'c1']));
        self::assertNotNull($match);
        self::assertSame('newsletter-click:c1:2:s1:1800000000', $match->eventKey);
        self::assertSame(['campaign' => 'c1', 'link' => 2, 'subscriber' => 's1'], $match->payload->values);
        self::assertNotNull($trigger->match($event, Options::none()));
        self::assertNull($trigger->match($event, Options::of(['campaign' => 'c2'])));
        self::assertNull($trigger->match(new stdClass(), Options::none()));
    }

    public function testSubscribeAndItsCompensation(): void
    {
        $news = $this->newsletter->list('news', false);
        $events = $this->newsletter->list('events');
        $id = $this->subscriber($news, 'ada@example.com');
        $action = new SubscribeAction($this->newsletter->subscriptions, $this->newsletter->subscribers, $this->newsletter->lists);
        $context = $this->context($id, ['list' => 'events']);

        self::assertSame('newsletter.subscribe', $action->describe()->type);
        self::assertTrue($action->describe()->compensable);
        $result = $action->execute($context);
        self::assertSame(['joined' => true, 'list' => $events->id], $result->values);
        self::assertSame(['joined' => false, 'list' => $events->id], $action->execute($context)->values);

        $action->compensate($context, Payload::of(['joined' => false, 'list' => $events->id]));
        self::assertSame(MembershipStatus::Active, $this->membershipStatus($id, $events->id));
        $action->compensate($this->context(null, ['list' => 'events']), $result);
        $action->compensate($context, Payload::of(['joined' => true]));
        self::assertSame(MembershipStatus::Active, $this->membershipStatus($id, $events->id));
        $action->compensate($context, $result);
        self::assertSame(MembershipStatus::Unsubscribed, $this->membershipStatus($id, $events->id));
        self::assertSame(['given application', 'given automation', 'withdrawn automation'], $this->consents());
    }

    public function testUnsubscribeAndItsCompensation(): void
    {
        $news = $this->newsletter->list('news', false);
        $events = $this->newsletter->list('events', false);
        $id = $this->subscriber($news, 'ada@example.com');
        $this->newsletter->subscriptions->subscribe($events, 'ada@example.com', Newsletter::consent());
        $action = new UnsubscribeAction($this->newsletter->subscriptions, $this->newsletter->subscribers, $this->newsletter->lists);
        $context = $this->context($id, ['list' => 'events']);

        self::assertSame('newsletter.unsubscribe', $action->describe()->type);
        $result = $action->execute($context);
        self::assertSame(['left' => true, 'list' => $events->id], $result->values);
        self::assertSame(['left' => false, 'list' => $events->id], $action->execute($context)->values);
        $action->compensate($context, Payload::of(['left' => false, 'list' => $events->id]));
        $action->compensate($context, Payload::of(['left' => true, 'list' => 'missing']));
        $action->compensate($this->context(null, []), $result);
        self::assertSame(MembershipStatus::Unsubscribed, $this->membershipStatus($id, $events->id));
        $action->compensate($context, $result);
        self::assertSame(MembershipStatus::Active, $this->membershipStatus($id, $events->id));
        self::assertSame(['given application', 'given application', 'withdrawn automation', 'given automation'], $this->consents());
    }

    /**
     * Someone an automation removed, who then asks to leave, is not added back when the automation is undone.
     */
    #[DataProvider('departures')]
    public function testADepartureAfterTheAutomationIsNotUndone(bool $everyList): void
    {
        $news = $this->newsletter->list('news', false);
        $events = $this->newsletter->list('events', false);
        $id = $this->subscriber($news, 'ada@example.com');
        $this->newsletter->subscriptions->subscribe($events, 'ada@example.com', Newsletter::consent());
        $action = new UnsubscribeAction($this->newsletter->subscriptions, $this->newsletter->subscribers, $this->newsletter->lists);
        $context = $this->context($id, ['list' => 'events']);
        $result = $action->execute($context);

        $this->newsletter->subscriptions->leave($id, $news->id);
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        self::assertSame($everyList, $this->newsletter->subscriptions->leave($id, $everyList ? null : $events->id));
        self::assertFalse($this->newsletter->subscriptions->leave($id, $events->id));
        $this->newsletter->subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());

        $action->compensate($context, $result);

        self::assertSame(MembershipStatus::Unsubscribed, $this->membershipStatus($id, $events->id));
        self::assertSame(['withdrawn automation', 'withdrawn unsubscribe'], $this->consents($events->id, ConsentAct::Withdrawn), 'Asked twice, kept once.');
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function departures(): iterable
    {
        yield 'from that list' => [false];
        yield 'from every list' => [true];
    }

    /**
     * The proof says who took the list away: an automation that finds it taken away already adds nothing to it, and what
     * happened to another list says nothing of this one.
     */
    public function testOnlyTheLastDepartureFromThatListTellsWhetherToUndoIt(): void
    {
        $news = $this->newsletter->list('news', false);
        $events = $this->newsletter->list('events', false);
        $id = $this->subscriber($news, 'ada@example.com');
        $subscriptions = $this->newsletter->subscriptions;
        self::assertFalse($subscriptions->undoLeave($id, $events), 'Nothing was ever said of that list.');
        self::assertFalse($subscriptions->undoLeave($id, $news), 'They are on it.');

        $subscriptions->subscribe($events, 'ada@example.com', Newsletter::consent());
        $subscriptions->leave($id, $events->id, source: ConsentSource::Automation);
        $subscriptions->leave($id, $events->id, source: ConsentSource::Automation);
        self::assertSame(['withdrawn automation'], $this->consents($events->id, ConsentAct::Withdrawn));

        $subscriptions->leave($id, $news->id);
        self::assertFalse($subscriptions->undoLeave($id, $news));
        self::assertSame(['withdrawn unsubscribe'], $this->consents($news->id, ConsentAct::Withdrawn));

        $subscriptions->subscribe($news, 'ada@example.com', Newsletter::consent());
        self::assertTrue($subscriptions->undoLeave($id, $events));
        self::assertSame(MembershipStatus::Active, $this->membershipStatus($id, $events->id));
        self::assertFalse($subscriptions->undoLeave($id, $events), 'It is undone already.');
    }

    public function testADepartureFromEveryListSkipsTheOnesAlreadyLeft(): void
    {
        $lists = [$this->newsletter->list('a', false), $this->newsletter->list('b', false), $this->newsletter->list('c', false)];
        $id = $this->subscriber($lists[0], 'ada@example.com');

        foreach ($lists as $list) {
            $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        }

        $this->newsletter->subscriptions->leave($id, $lists[0]->id);
        $this->newsletter->subscriptions->leave($id);

        foreach ($lists as $list) {
            self::assertSame(MembershipStatus::Unsubscribed, $this->membershipStatus($id, $list->id));
            self::assertCount(1, $this->consents($list->id, ConsentAct::Withdrawn));
        }
    }

    /**
     * The subscriber was forgotten between the two statements: there is nothing left to send.
     */
    public function testADeliveryForgottenMeanwhileIsNotQueued(): void
    {
        $id = $this->subscriber($this->newsletter->list('news', false), 'ada@example.com');
        $deliveries = self::createStub(DeliveryRepository::class);
        $deliveries->method('create')->willReturn(false);
        $deliveries->method('get')->willReturn(null);

        new SendAction($this->newsletter->subscribers, $deliveries, $this->newsletter->bus, $this->newsletter->clock)->execute($this->context($id, ['template' => 'welcome']));

        self::assertSame([], $this->newsletter->bus->messages(SendDelivery::class));
    }

    public function testAnActionNeedsASubscriberAndAList(): void
    {
        $news = $this->newsletter->list('news', false);
        $id = $this->subscriber($news, 'ada@example.com');
        $action = new SubscribeAction($this->newsletter->subscriptions, $this->newsletter->subscribers, $this->newsletter->lists);

        foreach ([[$this->context(null, ['list' => 'news']), 'The run is about no subscriber of the newsletter.'], [$this->context('nobody', ['list' => 'news']), 'The run is about no subscriber of the newsletter.'], [$this->context($id, ['list' => 'none']), "The subscriber's site has no list of that key."], [$this->context($id, []), "The subscriber's site has no list of that key."]] as [$context, $message]) {
            try {
                $action->execute($context);
                self::fail('Expected a failure.');
            } catch (ActionFailed $failed) {
                self::assertFalse($failed->retryable);
                self::assertSame($message, $failed->getMessage());
            }
        }
    }

    public function testSendQueuesTheTemplateOncePerStep(): void
    {
        $news = $this->newsletter->list('news', false);
        $id = $this->subscriber($news, 'ada@example.com');
        $action = new SendAction($this->newsletter->subscribers, $this->newsletter->deliveries, $this->newsletter->bus, $this->newsletter->clock);
        $context = $this->context($id, ['template' => 'welcome']);

        self::assertSame('newsletter.send', $action->describe()->type);
        self::assertFalse($action->describe()->compensable);
        $first = $action->execute($context);
        $this->newsletter->connection->executeStatement("UPDATE phil_newsletter_delivery SET status = 'sending'");
        $second = $action->execute($context);

        self::assertSame(['delivery' => Delivery::idForKey('run/step')], $first->values);
        self::assertSame($first->values, $second->values);
        self::assertEquals([new SendDelivery(Delivery::idForKey('run/step'))], $this->newsletter->bus->messages(SendDelivery::class));
        $delivery = $this->newsletter->deliveries->get(Delivery::idForKey('run/step'));
        self::assertSame([$id, null, 'welcome'], [$delivery?->subscriberId, $delivery?->campaignId, $delivery?->template]);

        $this->expectException(ActionFailed::class);
        $action->execute($this->context('nobody', ['template' => 'welcome']));
    }

    private function subscriber(MailingList $list, string $email): string
    {
        $this->newsletter->subscriptions->subscribe($list, $email, Newsletter::consent());

        return $this->newsletter->subscribers->byEmail(Site::default(), $email)->id ?? '';
    }

    private function membershipStatus(string $subscriberId, string $listId): ?MembershipStatus
    {
        return $this->newsletter->subscribers->membership($subscriberId, $listId)?->status;
    }

    /**
     * @param array<string, string> $options
     */
    private function context(?string $subject, array $options): ActionContext
    {
        return new ActionContext(RunId::fromString(str_repeat('a', 32)), AutomationId::fromString('a'), 'step', Options::of($options), Payload::empty(), $subject, [], 'run/step');
    }

    public function testTheComponentsDescribeTheirOptions(): void
    {
        $subscriptions = $this->newsletter->subscriptions;
        $subscribers = $this->newsletter->subscribers;
        $lists = $this->newsletter->lists;

        self::assertEquals([new OptionSpec('list', OptionType::Identifier, false, 'List key')], new AudienceTrigger(AudienceEventType::Confirmed, $lists)->describe()->options);
        self::assertEquals([new OptionSpec('campaign', OptionType::Identifier, false, 'Campaign')], new LinkClickedTrigger()->describe()->options);
        self::assertEquals([new OptionSpec('list', OptionType::Identifier, true, 'List key')], new SubscribeAction($subscriptions, $subscribers, $lists)->describe()->options);
        self::assertEquals([new OptionSpec('list', OptionType::Identifier, true, 'List key')], new UnsubscribeAction($subscriptions, $subscribers, $lists)->describe()->options);
        self::assertTrue(new UnsubscribeAction($subscriptions, $subscribers, $lists)->describe()->compensable);
        self::assertEquals([new OptionSpec('template', OptionType::Identifier, true, 'Template key')], new SendAction($subscribers, $this->newsletter->deliveries, $this->newsletter->bus, $this->newsletter->clock)->describe()->options);
    }

    /**
     * The queue refused the message of a delivery already kept: the step tried again queues it, until it is sent.
     */
    public function testAStepTriedAgainQueuesAMessageStillToSend(): void
    {
        $news = $this->newsletter->list('news', false);
        $id = $this->subscriber($news, 'ada@example.com');
        $action = new SendAction($this->newsletter->subscribers, $this->newsletter->deliveries, $this->newsletter->bus, $this->newsletter->clock);
        $context = $this->context($id, ['template' => 'welcome']);

        $this->newsletter->bus->failures = 1;

        try {
            $action->execute($context);
            self::fail('Expected the queue to refuse.');
        } catch (Throwable $throwable) {
            self::assertInstanceOf(TransportException::class, $throwable);
            self::assertSame([], $this->newsletter->bus->messages(SendDelivery::class));
        }

        $action->execute($context);
        self::assertEquals([new SendDelivery(Delivery::idForKey('run/step'))], $this->newsletter->bus->messages(SendDelivery::class));

        $delivery = $this->newsletter->deliveries->get(Delivery::idForKey('run/step'));
        self::assertInstanceOf(Delivery::class, $delivery);
        $delivery->sent($this->newsletter->clock->now());
        $this->newsletter->deliveries->save($delivery);
        $action->execute($context);
        self::assertCount(1, $this->newsletter->bus->messages(SendDelivery::class));
    }

    /**
     * @return list<string> the act and the source of each record of Ada, or of those of a list and an act
     */
    private function consents(?string $list = null, ?ConsentAct $act = null): array
    {
        $records = array_filter($this->newsletter->consents->history(Site::default(), 'ada@example.com'), static fn (ConsentRecord $record): bool => \in_array($list, [null, $record->listId], true) && \in_array($act, [null, $record->act], true));

        return array_values(array_map(static fn (ConsentRecord $record): string => $record->act->value.' '.$record->evidence->source->value, $records));
    }
}
