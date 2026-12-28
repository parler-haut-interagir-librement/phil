<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Application;

use Override;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Event\RecipientOptedIn;
use Phil\SmsBundle\Domain\Event\RecipientOptedOut;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Consents::class)]
final class ConsentsTest extends TestCase
{
    private RecordingDispatcher $events;

    private MockClock $clock;

    private Consents $consents;

    #[Override]
    protected function setUp(): void
    {
        $this->events = new RecordingDispatcher();
        $this->clock = new MockClock('2026-12-04 10:00:00');
        $this->consents = new Consents(new InMemoryConsentStore(), $this->clock, $this->events);
    }

    public function testANumberNobodyWithdrewIsOptedIn(): void
    {
        $phone = PhoneNumber::parse('+33612345678');

        self::assertFalse($this->consents->isOptedOut($phone));
        self::assertSame([], $this->consents->history($phone));
    }

    public function testAWithdrawalIsRecordedWithItsEvidenceAndTold(): void
    {
        $phone = PhoneNumber::parse('+33 6 12 34 56 78 ext. 12');

        self::assertTrue($this->consents->optOut($phone, ConsentSource::Keyword, 'Arrêt'));
        self::assertTrue($this->consents->isOptedOut(PhoneNumber::parse('+33612345678')));

        $history = $this->consents->history($phone);
        self::assertCount(1, $history);
        self::assertSame('+33612345678', $history[0]->phone);
        self::assertSame(ConsentStatus::OptedOut, $history[0]->status);
        self::assertSame(ConsentSource::Keyword, $history[0]->source);
        self::assertSame('Arrêt', $history[0]->evidence);
        self::assertEquals($this->clock->now(), $history[0]->at);
        self::assertEquals([new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now())], $this->events->events);
    }

    /**
     * Told again, since the listener may have failed the first time.
     */
    public function testASecondWithdrawalIsRecordedAndToldAsRepeated(): void
    {
        $phone = PhoneNumber::parse('+33612345678');
        $this->consents->optOut($phone, ConsentSource::Keyword, 'STOP');
        $this->clock->sleep(60);

        self::assertFalse($this->consents->optOut($phone, ConsentSource::ProviderReport, 'remote-event:1'));
        self::assertCount(2, $this->consents->history($phone));
        self::assertSame('remote-event:1', $this->consents->history($phone)[1]->evidence);
        self::assertEquals(new RecipientOptedOut('+33612345678', ConsentSource::ProviderReport, $this->clock->now(), repeated: true), $this->events->events[1]);
        self::assertTrue($this->consents->isOptedOut($phone));
    }

    public function testAWithdrawalAfterTheConsentWasGivenAgainIsNotRepeated(): void
    {
        $phone = PhoneNumber::parse('+33612345678');
        $this->consents->optOut($phone, ConsentSource::Keyword, 'STOP');
        $this->consents->optIn($phone, ConsentSource::Keyword, 'START');

        self::assertTrue($this->consents->optOut($phone, ConsentSource::Keyword, 'STOP'));
        self::assertEquals(new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now()), $this->events->events[2]);
    }

    public function testConsentGivenAgain(): void
    {
        $phone = PhoneNumber::parse('+33612345678');
        $this->consents->optOut($phone, ConsentSource::Keyword, 'STOP');
        $this->clock->sleep(60);

        self::assertTrue($this->consents->optIn($phone, ConsentSource::Keyword, 'START'));
        self::assertFalse($this->consents->isOptedOut($phone));
        self::assertSame(ConsentStatus::OptedIn, $this->consents->history($phone)[1]->status);
        self::assertEquals(new RecipientOptedIn('+33612345678', ConsentSource::Keyword, $this->clock->now()), $this->events->events[1]);
    }

    public function testConsentGivenByANumberThatNeverWithdrewIsRecordedButNotTold(): void
    {
        $phone = PhoneNumber::parse('+33612345678');

        self::assertFalse($this->consents->optIn($phone, ConsentSource::Application, 'Form of 2026-12-04'));
        self::assertCount(1, $this->consents->history($phone));
        self::assertSame([], $this->events->events);
    }

    public function testWithoutDispatcher(): void
    {
        $consents = new Consents(new InMemoryConsentStore(), $this->clock);

        self::assertTrue($consents->optOut(PhoneNumber::parse('+33612345678'), ConsentSource::Application, ''));
        self::assertTrue($consents->optIn(PhoneNumber::parse('+33612345678'), ConsentSource::Keyword, 'START'));
    }

    public function testTheKeyIsE164WithoutExtension(): void
    {
        self::assertSame('+15145550100', Consents::key(PhoneNumber::parse('514 555-0100 x 7', 'CA')));
    }
}
