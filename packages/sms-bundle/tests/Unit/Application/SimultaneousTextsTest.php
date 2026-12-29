<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\SmsReceiver;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Event\RecipientOptedIn;
use Phil\SmsBundle\Domain\Event\RecipientOptedOut;
use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Tests\Unit\Fixture\InterruptedConsentStore;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingTexter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Two texts of one number read by two processes at once, the second acting while the first writes.
 */
#[CoversClass(Consents::class)]
final class SimultaneousTextsTest extends TestCase
{
    private InMemoryConsentStore $store;

    private RecordingDispatcher $events;

    private MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryConsentStore();
        $this->events = new RecordingDispatcher();
        $this->clock = new MockClock('2026-12-04 10:05:00');
    }

    #[TestWith(['2026-12-04 10:00:00'])]
    #[TestWith(['2026-12-04 10:00:01'])]
    public function testAStopReadWhileAStartIsWrittenPrevails(string $stopSentAt): void
    {
        $texter = new RecordingTexter();
        $start = $this->consents(before: fn (): bool => $this->consents()->text($this->sms('STOP', $stopSentAt), ConsentStatus::OptedOut));

        new SmsReceiver($start, $texter, null, ['start' => 'Welcome back.'])->receive($this->sms('START', '2026-12-04 10:00:00'));

        self::assertTrue($this->consents()->isOptedOut($this->phone()));
        self::assertSame(['STOP', 'START'], $this->evidence());
        self::assertSame([], $texter->sent);
        self::assertEquals([new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now())], $this->events->events);
    }

    public function testAStopWrittenJustAfterAStartPrevails(): void
    {
        $start = $this->consents(after: fn (): bool => $this->consents()->text($this->sms('STOP', '2026-12-04 09:59:00'), ConsentStatus::OptedOut));

        self::assertFalse($start->text($this->sms('START', '2026-12-04 10:00:00'), ConsentStatus::OptedIn));
        self::assertTrue($this->consents()->isOptedOut($this->phone()));
        self::assertEquals([new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now())], $this->events->events);
    }

    public function testAStartSentAfterTheStopGivesTheConsentBack(): void
    {
        $start = $this->consents(before: fn (): bool => $this->consents()->text($this->sms('STOP', '2026-12-04 10:00:00'), ConsentStatus::OptedOut));

        self::assertTrue($start->text($this->sms('START', '2026-12-04 10:00:01'), ConsentStatus::OptedIn));
        self::assertFalse($this->consents()->isOptedOut($this->phone()));
        // The listeners were just told of the withdrawal: without this event, they would keep it.
        self::assertInstanceOf(RecipientOptedIn::class, $this->events->events[1]);
    }

    public function testAStopThatOvertakesAStartIsToldAsAChange(): void
    {
        $this->consents()->text($this->sms('STOP', '2026-12-04 09:00:00'), ConsentStatus::OptedOut);
        $stop = $this->consents(before: fn (): bool => $this->consents()->text($this->sms('START', '2026-12-04 10:00:00'), ConsentStatus::OptedIn));

        self::assertTrue($stop->text($this->sms('STOP', '2026-12-04 10:00:01'), ConsentStatus::OptedOut));
        self::assertTrue($this->consents()->isOptedOut($this->phone()));
        self::assertEquals(new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now(), repeated: false), $this->events->events[2]);
    }

    public function testAConsentTheApplicationRecordsAfterTheStopHolds(): void
    {
        $start = $this->consents(before: fn (): bool => $this->consents()->text($this->sms('STOP', '2026-12-04 10:00:00'), ConsentStatus::OptedOut));
        $start->text($this->sms('START', '2026-12-04 10:00:00'), ConsentStatus::OptedIn);

        self::assertTrue($this->consents()->optIn($this->phone(), ConsentSource::Application, 'Form'));
        self::assertFalse($this->consents()->isOptedOut($this->phone()));

        // An old START, which changes nothing, does not undo it either.
        self::assertTrue($this->consents()->text($this->sms('START', '2026-12-04 09:00:00'), ConsentStatus::OptedIn));
        self::assertFalse($this->consents()->isOptedOut($this->phone()));
    }

    /**
     * @param ?Closure(): mixed $before
     * @param ?Closure(): mixed $after
     */
    private function consents(?Closure $before = null, ?Closure $after = null): Consents
    {
        return new Consents(new InterruptedConsentStore($this->store, $before, $after), $this->clock, $this->events);
    }

    private function sms(string $body, string $sentAt): InboundSms
    {
        return new InboundSms($this->phone(), $body, new DateTimeImmutable($sentAt));
    }

    private function phone(): PhoneNumber
    {
        return PhoneNumber::parse('+33612345678');
    }

    /**
     * @return list<string>
     */
    private function evidence(): array
    {
        return array_map(static fn (ConsentRecord $record): string => $record->evidence, $this->store->history('+33612345678'));
    }
}
