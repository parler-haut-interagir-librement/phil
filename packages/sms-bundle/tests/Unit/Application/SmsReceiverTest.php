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
use Phil\SmsBundle\Tests\Unit\Fixture\FailingOnceDispatcher;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingTexter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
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

        self::assertSame(Keyword::Start, $this->receiver()->receive($this->sms('start', at: '2026-12-04 10:00:01')));
        self::assertFalse($this->consents->isOptedOut(PhoneNumber::parse('+33612345678')));
        self::assertSame(self::REPLIES['start'], $this->texter->sent[0]->getSubject());
        self::assertInstanceOf(RecipientOptedIn::class, $this->events->events[1]);
    }

    /**
     * The provider delivers the START again after the STOP, at the time it says for now: its identifier is known.
     */
    public function testAStartDeliveredAgainAfterAStopChangesNothing(): void
    {
        $phone = PhoneNumber::parse('+33612345678');
        $this->receiver()->receive($this->sms('START', id: 'SM1'));
        $this->receiver()->receive($this->sms('START', id: 'SM1'));
        self::assertCount(1, $this->consents->history($phone));
        self::assertSame(2, $this->answers(), 'delivered again since its answer was not known to have left');

        $this->receiver()->receive($this->sms('STOP', at: '2026-12-04 10:01:00', id: 'SM2'));
        self::assertSame(Keyword::Start, $this->receiver()->receive($this->sms('START', at: '2026-12-04 10:02:00', id: 'SM1')));

        self::assertTrue($this->consents->isOptedOut($phone));
        self::assertCount(2, $this->consents->history($phone));
        self::assertSame(3, $this->answers(), 'a number that withdrew is not told it is back');
        self::assertInstanceOf(SmsReceived::class, array_last($this->events->events));

        // Another START is a new wish.
        $this->receiver()->receive($this->sms('START', at: '2026-12-04 10:03:00', id: 'SM3'));
        self::assertFalse($this->consents->isOptedOut($phone));

        // And the STOP before it is known too.
        $this->receiver()->receive($this->sms('STOP', at: '2026-12-04 10:04:00', id: 'SM2'));
        self::assertFalse($this->consents->isOptedOut($phone));
        self::assertSame(4, $this->answers());
    }

    /**
     * Without an identifier, or for a first delivery that comes late, the time the text was sent decides.
     */
    #[TestWith(['2026-12-04 09:59:59', true])]
    #[TestWith(['2026-12-04 10:00:00.9', true])]
    #[TestWith(['2026-12-04 10:00:01', false])]
    public function testAStartSentBeforeTheStopChangesNothing(string $sent, bool $optedOut): void
    {
        // Read a minute after it was sent, and an older one read after it.
        $this->clock->modify('2026-12-04 10:01:00');
        $this->receiver()->receive($this->sms('STOP', id: ''));
        $this->receiver()->receive($this->sms('STOP', at: '2026-12-04 08:00:00', id: ''));

        $this->receiver()->receive($this->sms('START', at: $sent));

        self::assertSame($optedOut, $this->consents->isOptedOut(PhoneNumber::parse('+33612345678')));
        self::assertCount($optedOut ? 2 : 3, $this->texter->sent);
    }

    #[TestWith(['2026-12-04 10:00:00', true])]
    #[TestWith(['2026-12-04 10:00:01', false])]
    public function testAStartSentBeforeTheProvidersReportChangesNothing(string $sent, bool $optedOut): void
    {
        $phone = PhoneNumber::parse('+33612345678');
        $this->consents->optOut($phone, ConsentSource::ProviderReport, 'remote-event:EV1');
        $this->receiver()->receive($this->sms('START', at: $sent));

        self::assertSame($optedOut, $this->consents->isOptedOut($phone));
    }

    /**
     * A withdrawal holds however late it comes, and an old START is recorded while nothing was withdrawn since.
     */
    public function testAStopSentBeforeAStartWithdrawsTheConsentAllTheSame(): void
    {
        $phone = PhoneNumber::parse('+33612345678');
        $this->receiver()->receive($this->sms('STOP', at: '2026-12-04 09:00:00', id: 'SM1'));
        $this->receiver()->receive($this->sms('START', at: '2026-12-04 09:30:00', id: 'SM2'));
        $this->receiver()->receive($this->sms('START', at: '2026-12-04 08:00:00', id: 'SM3'));
        self::assertCount(3, $this->consents->history($phone));

        $this->receiver()->receive($this->sms('STOP', at: '2026-12-04 09:15:00', id: 'SM4'));
        self::assertTrue($this->consents->isOptedOut($phone));

        $record = $this->consents->history($phone)[3];
        self::assertSame([hash('sha256', 'SM4'), '09:15:00', '10:00:00'], [$record->messageDigest, $record->messageAt?->format('H:i:s'), $record->at->format('H:i:s')]);
    }

    #[TestWith(['SM1', 1])]
    #[TestWith(['SM2', 2])]
    public function testAStopAfterAFailedListenerCallsItAgain(string $second, int $records): void
    {
        $events = new FailingOnceDispatcher();
        $consents = new Consents(new InMemoryConsentStore(), $this->clock, $events);
        $receiver = new SmsReceiver($consents, $this->texter, $events, self::REPLIES);

        try {
            $receiver->receive($this->sms('STOP', id: 'SM1'));
            self::fail('The listener failed.');
        } catch (RuntimeException) {
            self::assertSame([], $this->texter->sent);
        }

        $sms = $this->sms('STOP', id: $second);
        self::assertTrue($consents->isOptedOut($sms->from), 'recorded before the listener is called');
        self::assertSame(Keyword::Stop, $receiver->receive($sms));
        self::assertEquals([new RecipientOptedOut('+33612345678', ConsentSource::Keyword, $this->clock->now(), repeated: true)], $events->handled);
        self::assertCount($records, $consents->history($sms->from));
        self::assertSame(1, $this->answers());
    }

    public function testAStartRepeatedOrAStopKnownBeforeItTellsNothing(): void
    {
        $this->receiver()->receive($this->sms('STOP', id: 'SM1'));
        $this->receiver()->receive($this->sms('START', at: '2026-12-04 10:01:00', id: 'SM2'));
        $told = \count($this->events->events);

        $this->receiver()->receive($this->sms('START', at: '2026-12-04 10:01:00', id: 'SM2'));
        $this->receiver()->receive($this->sms('START', at: '2026-12-04 10:02:00', id: 'SM3'));
        $this->receiver()->receive($this->sms('STOP', id: 'SM1'));

        self::assertSame([SmsReceived::class, SmsReceived::class, SmsReceived::class], array_map(get_class(...), \array_slice($this->events->events, $told)));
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
        self::assertSame(Keyword::Start, $receiver->receive($this->sms('START', at: '2026-12-04 10:00:01')));
        self::assertSame(Keyword::Help, $receiver->receive($this->sms('HELP')));
        self::assertSame([], $this->texter->sent);
    }

    public function testWithoutDispatcherOrReplies(): void
    {
        $receiver = new SmsReceiver($this->consents, $this->texter);

        self::assertSame(Keyword::Stop, $receiver->receive($this->sms('STOP')));
        self::assertSame([], $this->texter->sent);
    }

    private function answers(): int
    {
        return \count($this->texter->sent);
    }

    private function receiver(?string $from = null): SmsReceiver
    {
        return new SmsReceiver($this->consents, $this->texter, $this->events, self::REPLIES, $from);
    }

    private function sms(string $body, ?string $to = null, string $at = '2026-12-04 10:00:00', ?string $id = null): InboundSms
    {
        return new InboundSms(PhoneNumber::parse('+33612345678'), $body, new DateTimeImmutable($at), $to, $id);
    }
}
