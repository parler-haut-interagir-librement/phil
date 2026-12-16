<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\ForwardedMessage;
use Phil\InboundMailBundle\Domain\ThreadSubject;
use Phil\MimeReader\MimeReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThreadSubject::class)]
#[CoversClass(ForwardedMessage::class)]
final class ThreadSubjectTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function subjects(): iterable
    {
        yield 'no prefix' => ['Invoice 12', 'invoice 12'];
        yield 'one reply' => ['Re: Invoice 12', 'invoice 12'];
        yield 'replies and forwards' => ['RE: Fwd: FW: re: Invoice', 'invoice'];
        yield 'French, a space before the colon' => ['TR : RE : Réf : Facture', 'facture'];
        yield 'German, Nordic, Dutch, Italian' => ['AW: WG: SV: VS: VB: Antw: Doorst: Rif: Bestellung', 'bestellung'];
        yield 'a counter' => ['Re[2]: Re(3): Invoice', 'invoice'];
        yield 'one-letter Italian prefixes stay' => ['R: I: Ordine', 'r: i: ordine'];
        yield 'white space collapsed' => ["  Re:   Invoice \t 12  ", 'invoice 12'];
        yield 'nothing left' => ['Re: ', ''];
        yield 'a prefix inside stays' => ['Invoice Re: 12', 'invoice re: 12'];
        yield 'a word that starts like a prefix' => ['Review: done', 'review: done'];
        yield 'Unicode lowercased' => ['RE: ÉTÉ', 'été'];
        yield 'invalid UTF-8 scrubbed' => ["Re: caf\xE9", 'caf?'];
    }

    #[DataProvider('subjects')]
    public function testNormalize(string $subject, string $normalized): void
    {
        self::assertSame($normalized, ThreadSubject::normalize($subject));
    }

    public function testALongSubjectIsCut(): void
    {
        self::assertSame(ThreadSubject::MAX_BYTES, \strlen(ThreadSubject::normalize(str_repeat('a', ThreadSubject::MAX_BYTES + 10))));
    }

    public function testSame(): void
    {
        self::assertTrue(ThreadSubject::same('Re: Invoice', 'INVOICE'));
        self::assertFalse(ThreadSubject::same('Re: Invoice', 'Invoices'));
        self::assertFalse(ThreadSubject::same('Re:', ''), 'an empty subject names no thread');
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function dates(): iterable
    {
        yield 'with the day and a comment' => ['Tue, 1 Dec 2026 09:30:00 -0500 (EST)', '2026-12-01T09:30:00-05:00'];
        yield 'without the day' => ['01 Dec 2026 09:30:00 +0000', '2026-12-01T09:30:00+00:00'];
        yield 'without the seconds' => ['Tue, 1 Dec 2026 09:30 +0100', '2026-12-01T09:30:00+01:00'];
        yield 'neither' => ['1 Dec 2026 09:30 +0100', '2026-12-01T09:30:00+01:00'];
        yield 'folded white space' => ["Tue,  1 Dec 2026\r\n 09:30:00 -0500", '2026-12-01T09:30:00-05:00'];
        yield 'relative words are no date' => ['now', null];
        yield 'nothing' => ['', null];
    }

    #[DataProvider('dates')]
    public function testTheDateOfAForwardedMessage(string $date, ?string $read): void
    {
        $forwarded = ForwardedMessage::of(new MimeReader()->read("From: a@example.org, b@example.org\r\nDate: ".$date."\r\n\r\nHi"));

        self::assertSame($read, $forwarded->sentAt?->format(\DATE_ATOM));
        self::assertSame('a@example.org', $forwarded->from?->address);
        self::assertSame('', $forwarded->subject);
        self::assertNull($forwarded->messageId);
    }
}
