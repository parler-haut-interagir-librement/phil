<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\InboundSms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConsentRecord::class)]
#[CoversClass(InboundSms::class)]
final class ConsentRecordTest extends TestCase
{
    public function testARecordKeepsWhatItIsGiven(): void
    {
        $at = new DateTimeImmutable('2026-12-04 10:00:00');
        $record = new ConsentRecord('+33612345678', ConsentStatus::OptedOut, $at, ConsentSource::Keyword, str_repeat('é', ConsentRecord::MAX_EVIDENCE));

        self::assertSame('+33612345678', $record->phone);
        self::assertSame(ConsentStatus::OptedOut, $record->status);
        self::assertSame($at, $record->at);
        self::assertSame(ConsentSource::Keyword, $record->source);
        self::assertSame(ConsentRecord::MAX_EVIDENCE, mb_strlen($record->evidence));
        self::assertSame('+12', new ConsentRecord('+12', ConsentStatus::OptedIn, $at, ConsentSource::Application, '')->phone);
        self::assertSame('+'.str_repeat('9', 18), new ConsentRecord('+'.str_repeat('9', 18), ConsentStatus::OptedIn, $at, ConsentSource::Application, '')->phone);
    }

    #[TestWith(['33612345678'])]
    #[TestWith(['+0612345678'])]
    #[TestWith(['+1'])]
    #[TestWith(['+1234567890123456789'])]
    #[TestWith(['+33 612345678'])]
    #[TestWith(['x+33612345678'])]
    #[TestWith(['+33612345678x'])]
    #[TestWith(["+33612345678\n"])]
    public function testANumberNotInE164IsRefused(string $phone): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('A consent record names a number in E.164.');

        new ConsentRecord($phone, ConsentStatus::OptedOut, new DateTimeImmutable(), ConsentSource::Keyword, 'STOP');
    }

    #[TestWith([''])]
    #[TestWith(['SM1'])]
    #[TestWith(["9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08\n"])]
    #[TestWith(['x9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08'])]
    public function testAMessageIsNamedByItsDigest(string $digest): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('A consent record names a message by a SHA-256 digest.');

        new ConsentRecord('+33612345678', ConsentStatus::OptedOut, new DateTimeImmutable(), ConsentSource::Keyword, 'STOP', $digest);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badEvidence(): iterable
    {
        yield 'too long' => [str_repeat('a', ConsentRecord::MAX_EVIDENCE + 1)];
        yield 'not UTF-8' => ["caf\xE9"];
    }

    #[DataProvider('badEvidence')]
    public function testBadEvidenceIsRefused(string $evidence): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('The evidence of a consent record is UTF-8 of 2000 characters at most.');

        new ConsentRecord('+33612345678', ConsentStatus::OptedOut, new DateTimeImmutable(), ConsentSource::Keyword, $evidence);
    }

    public function testATextReceivedKeepsWhatItIsGiven(): void
    {
        $from = PhoneNumber::parse('+33612345678');
        $at = new DateTimeImmutable('2026-12-04 10:00:00');
        $sms = new InboundSms($from, str_repeat('é', InboundSms::MAX_LENGTH), $at, '+15145550100', 'SM9');

        self::assertSame($from, $sms->from);
        self::assertSame(InboundSms::MAX_LENGTH, mb_strlen($sms->body));
        self::assertSame($at, $sms->receivedAt);
        self::assertSame('+15145550100', $sms->to);
        self::assertSame('SM9', $sms->id);
        self::assertNull(new InboundSms($from, 'STOP', $at)->to);
        self::assertNull(new InboundSms($from, 'STOP', $at)->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badBodies(): iterable
    {
        yield 'too long' => [str_repeat('a', InboundSms::MAX_LENGTH + 1)];
        yield 'not UTF-8' => ["caf\xE9"];
    }

    #[DataProvider('badBodies')]
    public function testABadTextReceivedIsRefused(string $body): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('A text received is UTF-8 of 2000 characters at most.');

        new InboundSms(PhoneNumber::parse('+33612345678'), $body, new DateTimeImmutable());
    }
}
