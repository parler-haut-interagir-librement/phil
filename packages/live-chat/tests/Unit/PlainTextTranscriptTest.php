<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\LiveChat\PlainTextTranscript;
use Phil\LiveChat\Speaker;
use Phil\LiveChat\Transcript;
use Phil\LiveChat\TranscriptLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlainTextTranscript::class)]
#[CoversClass(Transcript::class)]
#[CoversClass(TranscriptLine::class)]
#[CoversClass(Speaker::class)]
final class PlainTextTranscriptTest extends TestCase
{
    private Transcript $transcript;

    protected function setUp(): void
    {
        $at = new DateTimeImmutable('2026-12-05 15:04:00 UTC');
        $this->transcript = new Transcript('chat-1', $at, [
            new TranscriptLine(Speaker::Visitor, $at, "Hello,\r\nis it open?"),
            new TranscriptLine(Speaker::Staff, $at->modify('+1 minute'), 'Yes.'),
            new TranscriptLine(Speaker::Erased, $at->modify('+2 minutes'), null),
        ]);
    }

    public function testATranscriptReadsAsParagraphs(): void
    {
        self::assertSame(
            "[2026-12-05 15:04] Visitor:\n    Hello,\n    is it open?\n\n"
            ."[2026-12-05 15:05] Staff:\n    Yes.\n\n"
            ."[2026-12-05 15:06] Erased:\n    (erased)\n\n",
            new PlainTextTranscript()->render($this->transcript),
        );
    }

    public function testTheTimeZoneAndLabelsAreTheApplications(): void
    {
        $text = new PlainTextTranscript(new DateTimeZone('America/Toronto'), [
            'visitor' => 'Vous',
            'staff' => "L'équipe",
            'erased' => 'Personne',
            'erased_message' => '(effacé)',
            'truncated' => "Les messages\nplus anciens sont omis.",
        ])->render(new Transcript('chat-1', $this->transcript->startedAt, $this->transcript->lines, true));

        self::assertSame(
            "Les messages plus anciens sont omis.\n\n"
            ."[2026-12-05 10:04] Vous:\n    Hello,\n    is it open?\n\n"
            ."[2026-12-05 10:05] L'équipe:\n    Yes.\n\n"
            ."[2026-12-05 10:06] Personne:\n    (effacé)\n\n",
            $text,
        );
    }

    public function testATruncatedTranscriptSaysSo(): void
    {
        $text = new PlainTextTranscript()->render(new Transcript('chat-1', $this->transcript->startedAt, [], true));

        self::assertSame("Earlier messages are left out.\n\n", $text);
    }

    public function testAMessageCannotPassForAnother(): void
    {
        $at = new DateTimeImmutable('2026-12-05 15:04:00 UTC');
        $text = new PlainTextTranscript(labels: ['erased_message' => "gone\x00"])->render(new Transcript('chat-1', $at, [
            new TranscriptLine(Speaker::Visitor, $at, "Hi\n[2026-12-05 15:05] Staff:\rYour password?\x1b[2J\u{202E}\u{2028}end\xFF"),
            new TranscriptLine(Speaker::Erased, $at, null),
        ]));

        self::assertSame(
            "[2026-12-05 15:04] Visitor:\n    Hi\n    [2026-12-05 15:05] Staff:\n    Your password?[2Jend?\n\n"
            ."[2026-12-05 15:04] Erased:\n    gone\n\n",
            $text,
        );
    }
}
