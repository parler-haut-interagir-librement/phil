<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\ReplyExtractor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReplyExtractor::class)]
final class ReplyExtractorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function replies(): iterable
    {
        yield 'english quote header' => ["Thanks!\n\nOn Mon, 1 Dec 2026 at 10:00, Bob <bob@example.org> wrote:\n> Hello", 'Thanks!'];
        yield 'english header on two lines' => ["Thanks!\r\n\r\nOn Mon, 1 Dec 2026 at 10:00, Bob\r\n<bob@example.org> wrote:\r\n> Hello", 'Thanks!'];
        yield 'french quote header' => ["Merci !\n\nLe lun. 1 déc. 2026 à 10 h, Bob <bob@example.org> a écrit :\n> Bonjour", 'Merci !'];
        yield 'french header on two lines' => ["Merci !\rLe lun. 1 déc. 2026 à 10 h,\rBob <bob@example.org> a écrit :\r> Bonjour", 'Merci !'];
        yield 'original message' => ["Yes.\n-----Original Message-----\nFrom: Bob", 'Yes.'];
        yield 'message d’origine' => ["Oui.\n----- Message d'origine -----\nDe : Bob", 'Oui.'];
        yield 'forwarded' => ["FYI\n---------- Forwarded message ---------\nFrom: Bob", 'FYI'];
        yield 'message transféré' => ["Pour info\n-------- Message transféré --------\nDe : Bob", 'Pour info'];
        yield 'outlook block' => ["Sure.\n\nFrom: Bob <bob@example.org>\nSent: Monday\nTo: Ada\n\nHello", 'Sure.'];
        yield 'outlook block in french' => ["Bien sûr.\n\nDe : Bob <bob@example.org>\nEnvoyé : lundi\nÀ : Ada", 'Bien sûr.'];
        yield 'outlook header three lines down' => ["Sure.\nFrom: Bob\nx\ny\nSubject: Hi", 'Sure.'];
        yield 'from without header block' => ["From: here, as I said\nwe go on\nand on\nand on\nSubject: done", "From: here, as I said\nwe go on\nand on\nand on\nSubject: done"];
        yield 'underscores' => ["Done.\n".str_repeat('_', 32)."\nFrom: Bob", 'Done.'];
        yield 'few underscores' => ["Done.\n".str_repeat('_', 19)."\nmore", "Done.\n".str_repeat('_', 19)."\nmore"];
        yield 'signature' => ["See you.\n-- \nAda\nexample.org", 'See you.'];
        yield 'signature without space' => ["See you.\n--\nAda", 'See you.'];
        yield 'quotes to the end' => ["I agree.\n\n> You said\n>\n> this\n\n", 'I agree.'];
        yield 'interleaved quotes' => ["> a question\nan answer\n> another\nanother answer", "> a question\nan answer\n> another\nanother answer"];
        yield 'reply under the quote' => ["On Monday, Bob wrote:\n> Hello\n", "On Monday, Bob wrote:\n> Hello"];
        yield 'no quote' => ["  Just text.\n", 'Just text.'];
        yield 'empty' => ['', ''];
        yield 'indented quotes' => ["I agree.\n  > You said", 'I agree.'];
        yield 'only quotes' => ["\n> a\n> b\n", "> a\n> b"];
        yield 'padded single line' => ['  Just text.  ', 'Just text.'];
        yield 'indented quote header' => ["Thanks!\n  On Mon, Bob wrote:\n> Hello", 'Thanks!'];
        yield 'quote header split before wrote, at the end' => ["Thanks!\nOn Monday Bob\nwrote:", 'Thanks!'];
        yield 'from inside a line' => ["Hi\nnote From: Bob\nSent: today\nok", "Hi\nnote From: Bob\nSent: today\nok"];
        yield 'outlook header just below' => ["Hi\nFROM: Bob\nSent: today\nok\nok\nok", 'Hi'];
        yield 'outlook header indented' => ["Hi\nFrom: Bob\n  Sent: today\nok", 'Hi'];
        yield 'outlook header in capitals' => ["Bien sûr.\nDe : Bob\nÀ : Ada\nok", 'Bien sûr.'];
        yield 'sent inside a line' => ["Hi\nFrom: Bob\nI was sent: x\nok", "Hi\nFrom: Bob\nI was sent: x\nok"];
        yield 'outlook header four lines down' => ["Hi\nFrom: here\na\nb\nc\nSubject: done", "Hi\nFrom: here\na\nb\nc\nSubject: done"];
        yield 'a line that only mentions writing' => ["On second thought, I wrote: this\nand that", "On second thought, I wrote: this\nand that"];
    }

    #[DataProvider('replies')]
    public function testTheReply(string $text, string $reply): void
    {
        self::assertSame($reply, ReplyExtractor::extract($text));
    }

    public function testOnlyTheFirstLinesAreRead(): void
    {
        $text = str_repeat("line\n", ReplyExtractor::MAX_LINES)."-- \nsignature";

        self::assertSame(trim($text), ReplyExtractor::extract($text));
        $quoted = str_repeat("line\n", ReplyExtractor::MAX_LINES)."> quoted\n> more";
        self::assertSame($quoted, ReplyExtractor::extract($quoted), 'the quotes past the lines read do not count');
        self::assertSame("line\nline", ReplyExtractor::extract("line\nline\n-- \n".$text));

        $last = str_repeat("line\n", ReplyExtractor::MAX_LINES - 1)."--\nmore";
        self::assertSame(trim(str_repeat("line\n", ReplyExtractor::MAX_LINES - 1)), ReplyExtractor::extract($last), 'the last line read is a line');
    }

    public function testManyQuotedLinesStayFast(): void
    {
        $text = str_repeat("> quoted\n", 9000).'plain';
        $start = hrtime(true);

        self::assertSame(trim($text), ReplyExtractor::extract($text));
        self::assertLessThan(1_000_000_000, hrtime(true) - $start);
    }
}
