<?php

declare(strict_types=1);

namespace Phil\MimeReader\Tests\Unit;

use Phil\MimeReader\Headers;
use Phil\MimeReader\HeaderValue;
use Phil\MimeReader\Limits;
use Phil\MimeReader\MimeReader;
use Phil\MimeReader\Part;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A sender must not hide an attachment from the analysis by writing a message that the reader of the recipient
 * understands otherwise: the attachment is found, or the part says it is incomplete.
 */
#[CoversClass(MimeReader::class)]
#[CoversClass(HeaderValue::class)]
#[CoversClass(Headers::class)]
#[CoversClass(Part::class)]
final class HiddenAttachmentTest extends TestCase
{
    private const string ZIP = "Content-Type: application/zip\nContent-Disposition: attachment; filename=a.zip\nContent-Transfer-Encoding: base64\n\nUEsDBA==\n";

    /**
     * @return iterable<string, array{string}>
     */
    public static function fieldsReadLikeTheOthers(): iterable
    {
        yield 'a plain boundary' => ['Content-Type: multipart/mixed; boundary=A'];
        yield 'a comment after the name' => ['Content-Type: multipart/mixed; boundary((c))="A"'];
        yield 'a comment after the type' => ['Content-Type: multipart/mixed (c); boundary=A'];
        yield 'a comment after the boundary' => ['Content-Type: multipart/mixed; boundary=A (c)'];
        yield 'a semicolon in a comment' => ['Content-Type: multipart/mixed (; boundary=B); boundary=A'];
        yield 'nested comments' => ['Content-Type: multipart/mixed (a(b)c); boundary=A'];
        yield 'an escape in a comment' => ['Content-Type: multipart/mixed (\\); boundary=B); boundary=A'];
        yield 'a space before the colon' => ["Content-Type \t: multipart/mixed; boundary=A"];
        yield 'a quoted type' => ['Content-Type: "multipart/mixed"; boundary=A'];
        yield 'the same field twice' => ["Content-Type: multipart/mixed; boundary=A\nContent-Type: multipart/mixed; boundary=A"];
        yield 'the same boundary twice' => ['Content-Type: multipart/mixed; boundary=A; boundary="A"'];
        yield 'the same boundary in both forms' => ['Content-Type: multipart/mixed; boundary=A; boundary*0=A'];
        yield 'the last parameter allowed' => ['Content-Type: multipart/mixed'.self::parameters(31).'; boundary=A'];
        yield 'the last field allowed' => [str_repeat("X: y\n", 499).'Content-Type: multipart/mixed; boundary=A'];
    }

    #[DataProvider('fieldsReadLikeTheOthers')]
    public function testTheAttachmentIsFound(string $fields): void
    {
        $message = new MimeReader()->read($fields."\n\n--A\n".self::ZIP.'--A--');

        self::assertFalse($message->incomplete);
        self::assertCount(1, $message->attachments());
        self::assertSame("PK\x03\x04", $message->attachments()[0]->content());
        self::assertFalse($message->attachments()[0]->incomplete);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fieldsReadInSeveralWays(): iterable
    {
        yield 'two boundaries' => ['Content-Type: multipart/mixed; boundary=A; boundary=B'];
        yield 'two boundaries, the last one used' => ['Content-Type: multipart/mixed; boundary=B; boundary=A'];
        yield 'a boundary and its sections' => ['Content-Type: multipart/mixed; boundary=B; boundary*0=A'];
        yield 'a section given twice' => ['Content-Type: multipart/mixed; boundary*0=B; boundary*0=A'];
        yield 'a missing section' => ['Content-Type: multipart/mixed; boundary*1=A'];
        yield 'a boundary written as an encoded word' => ['Content-Type: multipart/mixed; boundary="=?utf-8?q?B?="'];
        yield 'two types' => ["Content-Type: text/plain\nContent-Type: multipart/mixed; boundary=A"];
        yield 'a parameter too many' => ['Content-Type: multipart/mixed'.self::parameters(32).'; boundary=A'];
        yield 'a field too many' => [str_repeat("X: y\n", 500).'Content-Type: multipart/mixed; boundary=A'];
        yield 'carriage returns alone' => ["Subject: x\rContent-Type: multipart/mixed; boundary=A"];
        yield 'a comment never closed' => ['Content-Type: multipart/mixed; boundary=A; x=(c'];
        yield 'a multipart type that cannot be read' => ['Content-Type: multipart/mixed x; boundary=A'];
        yield 'a message type that cannot be read' => ['Content-Type: message/rfc822 x'];
        yield 'no boundary' => ['Content-Type: multipart/mixed'];
        yield 'a boundary found nowhere' => ['Content-Type: multipart/mixed; boundary=B'];
        yield 'a fragment of a message' => ['Content-Type: message/partial; id=1; number=1; total=2'];
    }

    #[DataProvider('fieldsReadInSeveralWays')]
    public function testThePartSaysItIsIncomplete(string $fields): void
    {
        self::assertTrue(new MimeReader()->read($fields."\n\n--A\n".self::ZIP.'--A--')->incomplete);
    }

    public function testAPartOpenedAfterTheClosingLineIsReported(): void
    {
        $reader = new MimeReader();
        $reopened = $reader->read("Content-Type: multipart/mixed; boundary=A\n\n--A\n\nx\n--A--\n--A\n".self::ZIP.'--A--');

        self::assertTrue($reopened->incomplete);
        self::assertCount(1, $reopened->parts);
        self::assertFalse($reader->read("Content-Type: multipart/mixed; boundary=A\n\n--A\n\nx\n--A--\nepilogue\n--A--\n--Ab\n")->incomplete);
    }

    public function testOnlyABlankMultipartHasNoPartWithoutBeingReported(): void
    {
        $reader = new MimeReader();

        self::assertFalse($reader->read("Content-Type: multipart/mixed; boundary=A\n\n")->incomplete);
        self::assertFalse($reader->read("Content-Type: multipart/mixed; boundary=A\n\n \t\r\n")->incomplete);
        self::assertTrue($reader->read("Content-Type: multipart/mixed; boundary=A\n\n \nx")->incomplete);

        $nested = $reader->read("Content-Type: multipart/mixed; boundary=A\n\n--A\nContent-Type: multipart/mixed; boundary=B\n\n \n\n--A--");
        self::assertFalse($nested->parts[0]->incomplete);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function encodings(): iterable
    {
        yield 'a comment' => ['base64 (c)', "PK\x03\x04", false];
        yield 'a semicolon' => ['base64;', "PK\x03\x04", false];
        yield 'quotes' => ['"Base64"', "PK\x03\x04", false];
        yield 'two encodings' => ["7bit\nContent-Transfer-Encoding: base64", 'UEsDBA==', true];
        yield 'an unknown encoding' => ['x-uuencode', 'UEsDBA==', true];
        yield '7bit' => ['7bit', 'UEsDBA==', false];
        yield '8bit' => ['8BIT', 'UEsDBA==', false];
        yield 'binary' => ['binary', 'UEsDBA==', false];
        yield 'quoted-printable' => ['quoted-printable', 'UEsDBA', false];
        yield 'none' => ['', 'UEsDBA==', false];
    }

    #[DataProvider('encodings')]
    public function testTheTransferEncodingIsReadOrReported(string $encoding, string $content, bool $incomplete): void
    {
        $part = new MimeReader()->read("Content-Transfer-Encoding: {$encoding}\n\nUEsDBA==");

        self::assertSame($content, $part->content());
        self::assertSame($incomplete, $part->incomplete);
    }

    public function testTheDispositionIsReadOrReported(): void
    {
        $reader = new MimeReader();

        self::assertTrue($reader->read("Content-Disposition: attachment (c)\n\nx")->isAttachment());
        self::assertTrue($reader->read("Content-Disposition: \"attachment\"\n\nx")->isAttachment());
        self::assertTrue($reader->read("Content-Disposition: inline\nContent-Disposition: attachment\n\nx")->incomplete);
        self::assertFalse($reader->read('Content-Disposition: attachment'.self::parameters(31)."; filename=a.zip\n\nx")->incomplete);
        self::assertTrue($reader->read('Content-Disposition: attachment'.self::parameters(32)."; filename=a.zip\n\nx")->incomplete);

        // The part reads its file name with the default limit, so a higher one here does not make it complete.
        $wide = new MimeReader(new Limits(maxParameters: 50));
        self::assertTrue($wide->read('Content-Disposition: attachment'.self::parameters(32)."; filename=a.zip\n\nx")->incomplete);
        $narrow = new MimeReader(new Limits(maxParameters: 1));
        self::assertTrue($narrow->read("Content-Disposition: attachment; a=1; filename=a.zip\n\nx")->incomplete);
    }

    public function testAnInvalidTypeThatHoldsNoPartsIsNotReported(): void
    {
        self::assertFalse(new MimeReader()->read("Content-Type: not a multipart\n\nx")->incomplete);
    }

    private static function parameters(int $count): string
    {
        return implode('', array_map(static fn (int $i): string => "; p{$i}=x", range(1, $count)));
    }
}
