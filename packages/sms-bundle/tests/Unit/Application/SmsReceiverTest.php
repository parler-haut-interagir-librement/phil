<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\SmsReceiver;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Event\RecipientOptedIn;
use Phil\SmsBundle\Domain\Event\RecipientOptedOut;
use Phil\SmsBundle\Domain\Event\SmsReceived;
use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Domain\Keyword;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingTexter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SmsReceiver::class)]
final class SmsReceiverTest extends TestCase
{
    private const array REPLIES = [
        'stop' => 'You will receive no more texts. Reply START to resume.',
        'start' => 'Welcome back.',
        'help' => 'Texts of the club. Reply STOP to stop them.',
    ];

    private RecordingTexter $texter;

    private RecordingDispatcher $events;

    private MockClock $clock;

    private Consents $consents;

    #[Override]
    protected function setUp(): void
    {
        $this->texter = new RecordingTexter();
        $this->events = new RecordingDispatcher();
        $this->clock = new MockClock('2026-12-04 10:00:00');
        $this->consents = new Consents(new InMemoryConsentStore(), $this->clock, $this->events);
    }

    public function testStopWithdrawsTheConsentAtOnceAndIsAnswered(): void
    {
        $sms = $this->sms('Arrêt !', to: '+15145550199');

        self::assertSame(Keyword::Stop, $this->receiver()->receive($sms));
        self::assertTrue($this->consents->isOptedOut($sms->from));
        self::assertSame('Arrêt !', $this->consents->history($sms->from)[0]->evidence);
        self::assertSame(ConsentSource::Keyword, $this->consents->history($sms->from)[0]->source);
        self::assertCount(1, $this->texter->sent);
        self::assertSame('+33612345678', $this->texter->sent[0]->getPhone());
        self::assertSame(self::REPLIES['stop'], $this->texter->sent[0]->getSubject());
        self::assertSame('+15145550199', $this->texter->sent[0]->getFrom());
        self::assertEquals([new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now()), new SmsReceived($sms, Keyword::Stop)], $this->events->events);
    }

    #[TestWith(["Arre\u{302}t !"])]
    #[TestWith(["DE\u{301}SABONNER"])]
    #[TestWith(['revoke'])]
    #[TestWith(['Opt out.'])]
    public function testEachWayToStopWithdrawsTheConsentWithTheTextAsProof(string $text): void
    {
        self::assertSame(Keyword::Stop, $this->receiver()->receive($this->sms($text)));

        $history = $this->consents->history(PhoneNumber::parse('+33612345678'));
        self::assertSame([ConsentStatus::OptedOut, $text], [array_last($history)?->status, array_last($history)?->evidence]);
    }

    public function testTheAnswerLeavesFromTheConfiguredSenderWhenTheTextNamesNone(): void
    {
        $this->receiver(from: '+15145550100')->receive($this->sms('STOP'));

        self::assertSame('+15145550100', $this->texter->sent[0]->getFrom());
    }

    public function testTheAnswerLeavesFromTheNumberTheTextWasSentToBeforeTheConfiguredSender(): void
    {
        $this->receiver(from: '+15145550100')->receive($this->sms('STOP', to: '+15145550199'));

        self::assertSame('+15145550199', $this->texter->sent[0]->getFrom());
    }

    public function testTheAnswerLeavesFromTheTransportsSenderWithoutOne(): void
    {
        $this->receiver()->receive($this->sms('STOP'));

        self::assertSame('', $this->texter->sent[0]->getFrom());
    }

    public function testStartGivesTheConsentBack(): void
    {
        $this->consents->optOut(PhoneNumber::parse('+33612345678'), ConsentSource::Keyword, 'STOP');

        self::assertSame(Keyword::Start, $this->receiver()->receive($this->sms('start')));
        self::assertFalse($this->consents->isOptedOut(PhoneNumber::parse('+33612345678')));
        self::assertSame(self::REPLIES['start'], $this->texter->sent[0]->getSubject());
        self::assertInstanceOf(RecipientOptedIn::class, $this->events->events[1]);
    }

    public function testHelpIsAnsweredAndChangesNothing(): void
    {
        self::assertSame(Keyword::Help, $this->receiver()->receive($this->sms('AIDE')));
        self::assertSame([], $this->consents->history(PhoneNumber::parse('+33612345678')));
        self::assertSame(self::REPLIES['help'], $this->texter->sent[0]->getSubject());
    }

    public function testAMessageIsToldAndNotAnswered(): void
    {
        $sms = $this->sms('Please stop by at noon');

        self::assertNull($this->receiver()->receive($sms));
        self::assertSame([], $this->texter->sent);
        self::assertSame([], $this->consents->history($sms->from));
        self::assertEquals([new SmsReceived($sms, null)], $this->events->events);
    }

    public function testAKeywordWithoutReplyIsNotAnswered(): void
    {
        $receiver = new SmsReceiver($this->consents, $this->texter, $this->events, ['stop' => null, 'start' => ' ']);

        self::assertSame(Keyword::Stop, $receiver->receive($this->sms('STOP')));
        self::assertSame(Keyword::Start, $receiver->receive($this->sms('START')));
        self::assertSame(Keyword::Help, $receiver->receive($this->sms('HELP')));
        self::assertSame([], $this->texter->sent);
    }

    public function testWithoutDispatcherOrReplies(): void
    {
        $receiver = new SmsReceiver($this->consents, $this->texter);

        self::assertSame(Keyword::Stop, $receiver->receive($this->sms('STOP')));
        self::assertSame([], $this->texter->sent);
    }

    private function receiver(?string $from = null): SmsReceiver
    {
        return new SmsReceiver($this->consents, $this->texter, $this->events, self::REPLIES, $from);
    }

    private function sms(string $body, ?string $to = null): InboundSms
    {
        return new InboundSms(PhoneNumber::parse('+33612345678'), $body, new DateTimeImmutable('2026-12-04 10:00:00'), $to);
    }
}
