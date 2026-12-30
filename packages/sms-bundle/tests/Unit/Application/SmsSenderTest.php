<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Application;

use Override;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\SmsSender;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\Encoding;
use Phil\SmsBundle\Domain\Event\SmsSent;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\Exception\NumberRefused;
use Phil\SmsBundle\Domain\Exception\RecipientOptedOut;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingTexter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Stringable;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SmsSender::class)]
final class SmsSenderTest extends TestCase
{
    private RecordingTexter $texter;

    private RecordingDispatcher $events;

    private Consents $consents;

    #[Override]
    protected function setUp(): void
    {
        $this->texter = new RecordingTexter();
        $this->events = new RecordingDispatcher();
        $this->consents = new Consents(new InMemoryConsentStore(), new MockClock());
    }

    public function testATextIsSentInE164AndTold(): void
    {
        $sent = $this->sender(from: '+15145550100')->send(PhoneNumber::parse('+33 6 12 34 56 78 x 3'), 'Rendez-vous à 9 h.');

        self::assertSame('SM1', $sent?->getMessageId());
        self::assertCount(1, $this->texter->sent);
        self::assertSame('+33612345678', $this->texter->sent[0]->getPhone());
        self::assertSame('Rendez-vous à 9 h.', $this->texter->sent[0]->getSubject());
        self::assertSame('+15145550100', $this->texter->sent[0]->getFrom());
        self::assertEquals([new SmsSent('+33612345678', 1, 'SM1')], $this->events->events);
    }

    public function testWithoutSenderTheTransportChooses(): void
    {
        $this->sender()->send(PhoneNumber::parse('+15145550100'), 'Hello');

        self::assertSame('', $this->texter->sent[0]->getFrom());
    }

    public function testATransportGivingNoMessageIsTold(): void
    {
        $this->texter = new RecordingTexter(null);

        self::assertNull($this->sender()->send(PhoneNumber::parse('+33612345678'), 'Hello'));
        self::assertEquals([new SmsSent('+33612345678', 1, null)], $this->events->events);
    }

    public function testWithoutDispatcher(): void
    {
        $sender = new SmsSender($this->texter, $this->consents);

        self::assertNotNull($sender->send(PhoneNumber::parse('+33612345678'), 'Hello'));
    }

    #[TestWith([''])]
    #[TestWith([" \n "])]
    public function testAnEmptyTextIsRefused(string $body): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('A text says something.');

        $this->sender()->send(PhoneNumber::parse('+33612345678'), $body);
    }

    public function testATextOfTheMostSegmentsAllowedIsSent(): void
    {
        $this->sender(maxSegments: 2)->send(PhoneNumber::parse('+33612345678'), str_repeat('a', 306));

        self::assertEquals([new SmsSent('+33612345678', 2, 'SM1')], $this->events->events);
    }

    public function testATextOfMoreSegmentsIsRefused(): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('The text takes 3 segments, more than the 2 allowed.');

        $this->sender(maxSegments: 2)->send(PhoneNumber::parse('+33612345678'), str_repeat('a', 307));
    }

    public function testTenSegmentsByDefault(): void
    {
        $sender = new SmsSender($this->texter, $this->consents);
        $sender->send(PhoneNumber::parse('+33612345678'), str_repeat('a', 1530));

        $this->expectException(InvalidSms::class);

        $sender->send(PhoneNumber::parse('+33612345678'), str_repeat('a', 1531));
    }

    public function testANumberInNoPlanIsRefused(): void
    {
        $this->expectException(NumberRefused::class);
        $this->expectExceptionMessageIs('The number "+19995550100" is in no numbering plan.');

        $this->sender(requireMobile: false)->send(PhoneNumber::parse('+19995550100'), 'Hello');
    }

    public function testAFixedLineIsRefused(): void
    {
        try {
            $this->sender()->send(PhoneNumber::parse('+33123456789'), 'Hello');
            self::fail('A fixed line received a text.');
        } catch (NumberRefused $numberRefused) {
            self::assertSame('The number "+33123456789" is not a mobile number.', $numberRefused->getMessage());
        }

        self::assertSame([], $this->texter->sent);
    }

    public function testMobileByDefault(): void
    {
        $this->expectException(NumberRefused::class);

        new SmsSender($this->texter, $this->consents)->send(PhoneNumber::parse('+80012345678'), 'Hello');
    }

    public function testAFixedLineIsSentToWhenTheBundleIsToldSo(): void
    {
        $this->sender(requireMobile: false)->send(PhoneNumber::parse('+33123456789'), 'Hello');

        self::assertCount(1, $this->texter->sent);
    }

    public function testARecipientWhoWithdrewReceivesNothing(): void
    {
        $this->consents->optOut(PhoneNumber::parse('+33612345678'), ConsentSource::Keyword, 'STOP');

        try {
            $this->sender()->send(PhoneNumber::parse('+33612345678'), 'Hello');
            self::fail('A recipient who withdrew received a text.');
        } catch (RecipientOptedOut $recipientOptedOut) {
            self::assertSame('The number "+33612345678" withdrew its consent to receive texts.', $recipientOptedOut->getMessage());
        }

        self::assertSame([], $this->texter->sent);
        self::assertSame([], $this->events->events);
    }

    public function testThePreview(): void
    {
        $preview = $this->sender()->preview('Coût : 5 €');

        self::assertSame(Encoding::Ucs2, $preview->encoding);
        self::assertSame(['û'], $preview->ucs2Triggers);
    }

    public function testThePreviewCountsTheTextOnceItsParametersAreInIt(): void
    {
        $body = str_repeat('A', 153).'{code}';
        $sender = $this->sender();

        self::assertSame(2, $sender->preview($body)->segments);

        $preview = $sender->preview($body, ['{code}' => 123456]);

        self::assertSame(159, $preview->units);
        self::assertSame(1, $preview->segments);
        self::assertSame(['Œ'], $sender->preview('Hi {name}', ['{name}' => 'Œdipe'])->ucs2Triggers);
    }

    public function testATextIsSentWithItsParameters(): void
    {
        $this->sender(maxSegments: 1)->send(PhoneNumber::parse('+33612345678'), str_repeat('A', 153).'{code}', ['{code}' => '123456']);

        self::assertSame(str_repeat('A', 153).'123456', $this->texter->sent[0]->getSubject());
        self::assertEquals([new SmsSent('+33612345678', 1, 'SM1')], $this->events->events);
    }

    public function testAValueIsNotReadForPlaceholders(): void
    {
        $name = new class implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return '{code}';
            }
        };
        $this->sender()->send(PhoneNumber::parse('+33612345678'), '{name}: {code}', ['{name}' => $name, '{code}' => 7]);

        self::assertSame('{code}: 7', $this->texter->sent[0]->getSubject());
    }

    public function testATextItsParametersMakeTooLongIsRefused(): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('The text takes 2 segments, more than the 1 allowed.');

        $this->sender(maxSegments: 1)->send(PhoneNumber::parse('+33612345678'), 'Hello {name}', ['{name}' => str_repeat('a', 155)]);
    }

    public function testATextItsParametersLeaveEmptyIsRefused(): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('A text says something.');

        $this->sender()->send(PhoneNumber::parse('+33612345678'), '{note}', ['{note}' => '']);
    }

    private function sender(bool $requireMobile = true, int $maxSegments = 10, ?string $from = null): SmsSender
    {
        return new SmsSender($this->texter, $this->consents, $this->events, $requireMobile, $maxSegments, $from);
    }
}
