<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\DeliveryStatus;
use Phil\SmsBundle\Domain\Event\DeliveryReported;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Infrastructure\RemoteEvent\SmsEventConsumer;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerDeliveryEvent;
use Symfony\Component\RemoteEvent\Event\Sms\SmsEvent;
use Symfony\Component\RemoteEvent\RemoteEvent;

#[CoversClass(SmsEventConsumer::class)]
final class SmsEventConsumerTest extends TestCase
{
    private RecordingDispatcher $events;

    private Consents $consents;

    #[Override]
    protected function setUp(): void
    {
        $this->events = new RecordingDispatcher();
        $this->consents = new Consents(new InMemoryConsentStore(), new MockClock());
    }

    public function testAnUnsubscriptionWithdrawsTheConsentWithTheReportAsProof(): void
    {
        new SmsEventConsumer($this->consents, $this->events)->consume($this->event(SmsEvent::UNSUBSCRIBED, '+33 6 12 34 56 78'));

        $phone = PhoneNumber::parse('+33612345678');
        self::assertTrue($this->consents->isOptedOut($phone));
        self::assertSame(ConsentSource::ProviderReport, $this->consents->history($phone)[0]->source);
        self::assertSame('remote-event:EV1', $this->consents->history($phone)[0]->evidence);
        self::assertSame([], $this->events->events);
    }

    public function testANumberWithoutCountryCodeIsReadInTheDefaultRegion(): void
    {
        new SmsEventConsumer($this->consents, $this->events, 'CA')->consume($this->event(SmsEvent::UNSUBSCRIBED, '514 555-0100'));

        self::assertTrue($this->consents->isOptedOut(PhoneNumber::parse('+15145550100')));
    }

    #[TestWith([SmsEvent::DELIVERED, DeliveryStatus::Delivered])]
    #[TestWith([SmsEvent::FAILED, DeliveryStatus::Failed])]
    #[TestWith([SmsEvent::CLICKED, DeliveryStatus::Clicked])]
    public function testADeliveryReportIsTold(string $name, DeliveryStatus $status): void
    {
        new SmsEventConsumer($this->consents, $this->events)->consume($this->event($name, '+33612345678'));

        self::assertEquals([new DeliveryReported('+33612345678', $status, 'EV1')], $this->events->events);
        self::assertSame([], $this->consents->history(PhoneNumber::parse('+33612345678')));
    }

    public function testAnotherReportIsLeftAlone(): void
    {
        new SmsEventConsumer($this->consents, $this->events)->consume($this->event('queued', '+33612345678'));

        self::assertSame([], $this->events->events);
        self::assertSame([], $this->consents->history(PhoneNumber::parse('+33612345678')));
    }

    #[TestWith([''])]
    #[TestWith(['514 555-0100'])]
    #[TestWith(['not a number'])]
    public function testAReportNamingNoNumberIsLeftAlone(string $phone): void
    {
        $consumer = new SmsEventConsumer($this->consents, $this->events);
        $consumer->consume($this->event(SmsEvent::UNSUBSCRIBED, $phone));
        $consumer->consume($this->event(SmsEvent::DELIVERED, $phone));

        self::assertSame([], $this->events->events);
    }

    public function testAnEventOfAnotherKindIsLeftAlone(): void
    {
        $consumer = new SmsEventConsumer($this->consents, $this->events);
        $consumer->consume(new RemoteEvent(SmsEvent::UNSUBSCRIBED, 'EV1', []));
        $consumer->consume(new MailerDeliveryEvent(MailerDeliveryEvent::DELIVERED, 'EV2', []));

        self::assertSame([], $this->events->events);
    }

    public function testWithoutDispatcher(): void
    {
        $consumer = new SmsEventConsumer($this->consents);
        $consumer->consume($this->event(SmsEvent::DELIVERED, '+33612345678'));
        $consumer->consume($this->event(SmsEvent::UNSUBSCRIBED, '+33612345678'));

        self::assertTrue($this->consents->isOptedOut(PhoneNumber::parse('+33612345678')));
    }

    private function event(string $name, string $phone): SmsEvent
    {
        $event = new SmsEvent($name, 'EV1', []);
        $event->setRecipientPhone($phone);

        return $event;
    }
}
