<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use Phil\PodcastBundle\Application\EpisodeTexts;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\Transcript;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrineEpisodeRepository;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\TimedText\ChapterFormat;
use Phil\TimedText\Exception\TimedTextException;
use Phil\TimedText\TranscriptFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DoctrineEpisodeRepository::class)]
#[CoversClass(EpisodeTexts::class)]
final class EpisodeTextsTest extends WorldTestCase
{
    private const string UNKNOWN = '01a2afb6-1e0b-7b55-88f5-c554316961c1';

    /**
     * Whatever a transcript came as, it is kept as WebVTT with the names of its voices, which is what Apple Podcasts reads.
     *
     * @return iterable<string, array{TranscriptFormat, string, string}>
     */
    public static function transcripts(): iterable
    {
        yield 'WebVTT, without its styles and its comments' => [TranscriptFormat::WebVtt, "WEBVTT - secret title\n\nNOTE secret\n\nSTYLE\n::cue { color: red }\n\n00:00.000 --> 00:01.000\n<v Ada>Hello & all</v>\n", '<v Ada>Hello & all'];
        yield 'SRT' => [TranscriptFormat::Srt, "1\n00:00:00,000 --> 00:00:01,000\nHello\n", 'Hello'];
        yield 'JSON' => [TranscriptFormat::Json, '{"version":"1.0.0","segments":[{"speaker":"Ada","startTime":0,"endTime":1,"body":"Hello"}]}', '<v Ada>Hello'];
        yield 'HTML' => [TranscriptFormat::Html, '<cite>Ada:</cite><time>0:00</time><p>Hello</p>', '<v Ada>Hello'];
    }

    #[DataProvider('transcripts')]
    public function testATranscriptIsKeptAsWebVtt(TranscriptFormat $format, string $content, string $expected): void
    {
        $id = $this->world->draft()->id;
        $this->world->texts->saveTranscript(strtoupper($id), 'fr-CA', $content, $format);
        $kept = (string) $this->world->afresh(fn (): ?Transcript => $this->world->episodeRows->transcript(strtoupper($id), 'fr-ca'))?->webVtt();
        self::assertStringStartsWith("WEBVTT\n\n00:00:00.000 --> ", $kept);
        self::assertStringContainsString($expected, $kept);
        self::assertStringNotContainsString('secret', $kept);
        self::assertStringNotContainsString('color', $kept);
    }

    public function testATranscriptTakesThePlaceOfTheOneOfItsLanguage(): void
    {
        $id = $this->world->draft()->id;

        foreach (['fr-CA' => 'Un', 'fr-ca' => 'Deux', 'en' => 'Three'] as $language => $text) {
            $this->world->texts->saveTranscript($id, $language, $this->vtt($text), TranscriptFormat::WebVtt);
        }

        $this->world->entityManager->clear();
        self::assertSame([$id => ['en', 'fr-ca']], $this->world->episodeRows->transcriptLanguages([$id]));
        self::assertSame([], $this->world->episodeRows->transcriptLanguages([]));
        self::assertSame([$id => ['en' => false, 'fr-ca' => false]], $this->world->episodeRows->captionsByLanguage([$id]));
        self::assertStringContainsString('Deux', (string) $this->world->episodeRows->transcript($id, 'fr-ca')?->webVtt());
        self::assertTrue($this->world->texts->removeTranscript(strtoupper($id), 'FR-ca'));
        self::assertFalse($this->world->texts->removeTranscript($id, 'fr-ca'));
        self::assertSame([$id => ['en']], $this->world->episodeRows->transcriptLanguages([$id]));
        self::assertRefused(Refusal::Language, fn (): bool => $this->world->texts->removeTranscript($id, 'french'));
    }

    public function testATranscriptIsRefused(): void
    {
        $id = $this->world->draft()->id;
        $save = fn (string $content, TranscriptFormat $format = TranscriptFormat::WebVtt) => $this->world->texts->saveTranscript($id, 'en', $content, $format);
        self::assertRefused(Refusal::TimedTextEmpty, static fn () => $save("WEBVTT\n"));
        self::assertInstanceOf(TimedTextException::class, self::assertRefused(Refusal::TimedText, static fn () => $save('Hello'))->getPrevious());
        self::assertRefused(Refusal::Language, fn () => $this->world->texts->saveTranscript($id, 'english', $this->vtt('Hello'), TranscriptFormat::WebVtt));
        // As it comes it is within the limits of a cue, but every `&` becomes `&amp;` once kept.
        self::assertRefused(Refusal::TimedText, static fn () => $save((string) json_encode(['version' => '1.0.0', 'segments' => [['startTime' => 0, 'endTime' => 1, 'body' => str_repeat('&', 65_536)]]]), TranscriptFormat::Json));
        self::assertSame(0, $this->world->rows(Transcript::TABLE));
    }

    public function testTheSizeOfATranscriptIsBounded(): void
    {
        $id = $this->world->draft()->id;
        $cue = "00:00:00.000 --> 00:00:01.000\n".str_repeat('a', 65_000)."\n\n";
        $content = "WEBVTT\n\n".str_repeat($cue, 64);
        // The writer ends the file with one line break.
        $content = rtrim($content)."\n";

        $last = 4_194_304 - \strlen($content) - 32;
        $full = $content."\n00:00:02.000 --> 00:00:03.000\n".str_repeat('b', $last)."\n";
        self::assertSame(4_194_304, \strlen($full));
        $this->world->texts->saveTranscript($id, 'en', $full, TranscriptFormat::WebVtt);
        self::assertSame($full, $this->world->episodeRows->transcript($id, 'en')?->webVtt());
        self::assertRefused(Refusal::TimedText, fn () => $this->world->texts->saveTranscript($id, 'fr', $full."\n", TranscriptFormat::WebVtt));

        // Small as it comes, and one byte over once kept.
        $json = json_encode(['version' => '1.0.0', 'segments' => array_fill(0, 65, ['startTime' => 0, 'endTime' => 1, 'body' => str_repeat('&', 13_000)])]);
        self::assertLessThan(1_000_000, \strlen((string) $json));
        self::assertRefused(Refusal::TimedText, fn () => $this->world->texts->saveTranscript($id, 'fr', (string) $json, TranscriptFormat::Json));
    }

    public function testTheChaptersAreKeptAsJson(): void
    {
        $id = $this->world->draft()->id;
        $this->world->texts->saveChapters(strtoupper($id), "WEBVTT\n\n00:00.000 --> 01:00.000\nOne\n\n01:00.000 --> 02:00.000\nTwo\n", ChapterFormat::WebVtt);
        $chapters = $this->world->afresh(fn (): ?Chapters => $this->world->episodeRows->chapters(strtoupper($id)));
        self::assertSame(['One', 'Two'], array_column($this->items((string) $chapters?->json()), 'title'));

        $this->world->texts->saveChapters($id, '{"version":"1.2.0","chapters":[{"startTime":0,"title":"Alone"}]}', ChapterFormat::Json);
        self::assertSame(['Alone'], array_column($this->items((string) $this->world->afresh(fn (): ?Chapters => $this->world->episodeRows->chapters($id))?->json()), 'title'));
        self::assertSame([[$id], []], [$this->world->episodeRows->withChapters([$id, self::UNKNOWN]), $this->world->episodeRows->withChapters([])]);
        self::assertTrue($this->world->texts->removeChapters(strtoupper($id)));
        self::assertFalse($this->world->texts->removeChapters($id));
        self::assertSame(0, $this->world->rows(Chapters::TABLE));
    }

    public function testTheChaptersAreRefused(): void
    {
        $id = $this->world->draft()->id;
        $save = fn (string $content) => $this->world->texts->saveChapters($id, $content, ChapterFormat::Json);
        $list = static fn (int $count, string $more = ''): string => '{"version":"1.2.0","chapters":['.implode(',', array_fill(0, $count, '{"startTime":0'.$more.'}')).']}';
        self::assertRefused(Refusal::TimedTextEmpty, static fn () => $save($list(0)));

        foreach (['{', $list(1001), $list(1, ',"url":"javascript:alert(1)"')] as $refused) {
            self::assertInstanceOf(TimedTextException::class, self::assertRefused(Refusal::TimedText, static fn () => $save($refused))->getPrevious());
        }

        self::assertSame(0, $this->world->rows(Chapters::TABLE));
        $save($list(1000));
        $save(str_pad($list(1), 1_048_576));
        self::assertRefused(Refusal::TimedText, static fn () => $save(str_pad($list(1), 1_048_577)));
    }

    public function testTheTextsOfNoEpisodeAreNotKept(): void
    {
        try {
            $this->world->texts->saveChapters(self::UNKNOWN, '{"version":"1.2.0","chapters":[{"startTime":0}]}', ChapterFormat::Json);
            self::fail('The episode was found.');
        } catch (NotFound) {
            self::assertSame(0, $this->world->rows(Chapters::TABLE));
        }

        $this->expectExceptionObject(NotFound::of('episode'));
        $this->world->texts->saveTranscript(self::UNKNOWN, 'en', $this->vtt('Hello'), TranscriptFormat::WebVtt);
    }

    private function vtt(string $text): string
    {
        return "WEBVTT\n\n00:00.000 --> 00:01.000\n".$text."\n";
    }

    /**
     * @return array<array-key, mixed>
     */
    private function items(string $json): array
    {
        $file = json_decode($json, true);

        return \is_array($file) && \is_array($file['chapters'] ?? null) ? $file['chapters'] : [];
    }
}
