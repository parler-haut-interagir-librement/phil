<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\SpeakersBundle\Application\Contract\SlideInspector;
use Phil\SpeakersBundle\Application\SlidesType;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Event\SlidesChanged;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

#[CoversClass(TalkSlides::class)]
#[CoversClass(SlidesType::class)]
#[CoversClass(SlidesChanged::class)]
#[CoversClass(DoctrineTalkRepository::class)]
final class TalkSlidesTest extends TestCase
{
    use Refused;

    private const string ODP = 'application/vnd.oasis.opendocument.presentation';

    private World $world;

    private string $talk;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->talk = $this->world->talk()->id;
        $this->world->listeners->forget();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->world->removeFiles();
    }

    public function testAFileIsKeptThenRemoved(): void
    {
        $slides = $this->world->slides->addFile(strtoupper($this->talk), ' Deck ', $this->world->file("%PDF-1.7\nabc"));

        self::assertSame(['Deck', $this->talk.'/'.$slides->id.'.pdf', 'application/pdf', 12, SlidesAudience::Speakers], [$slides->label, $slides->file, $slides->mimeType, $slides->size, $slides->audience]);
        self::assertEquals([new SlidesChanged($this->talk)], $this->world->listeners->heard());
        $stream = $this->world->slides->read($slides);
        self::assertIsResource($stream);
        self::assertSame("%PDF-1.7\nabc", stream_get_contents($stream));

        $this->world->slides->remove(strtoupper($this->talk), strtoupper($slides->id));
        self::assertSame([], $this->world->files());
        self::assertNull($this->world->slides->read($slides));
        self::assertCount(2, $this->world->listeners->heard());
        self::assertNotFound('slides', fn () => $this->world->slides->remove($this->talk, $slides->id));
    }

    public function testAnAddress(): void
    {
        $slides = $this->world->slides->addAddress($this->talk, 'Deck', 'https://example.org/deck');

        self::assertSame([null, SlidesAudience::Speakers], [$this->world->slides->read($slides), $slides->audience]);
        self::assertEquals([new SlidesChanged($this->talk)], $this->world->listeners->heard());
        self::assertRefused(Refusal::Link, fn (): Slides => $this->world->slides->addAddress($this->talk, 'Deck', 'javascript:alert(1)'));
        self::assertNotFound('talk', fn (): Slides => $this->world->slides->addAddress('0192d3a4-5b6c-7def-8123-456789abcdef', 'Deck', 'https://example.org/deck'));
        $this->world->slides->remove($this->talk, $slides->id);
        self::assertSame([], $this->world->talkRows->slidesOf([$this->talk]));
    }

    public function testTheSlidesOfAnotherTalkAreNotRemoved(): void
    {
        $slides = $this->world->slides->addAddress($this->talk, 'Deck', 'https://example.org/deck');
        $other = $this->world->talk();

        self::assertNotFound('slides', fn () => $this->world->slides->remove($other->id, $slides->id));
        self::assertNotFound('slides', fn () => $this->world->slides->remove($this->talk, $slides->id."\0"));
        self::assertNotNull($this->world->talkRows->slides($slides->id));
        self::assertFalse($this->world->talkRows->removeSlides($slides->id."\0"));
    }

    public function testAFullTalkOrOneThatIsGoneKeepsNoFile(): void
    {
        for ($added = 0; $added < 3; ++$added) {
            $this->world->slides->addFile($this->talk, 'Deck', $this->world->file());
        }

        self::assertRefused(Refusal::TooManySlides, fn (): Slides => $this->world->slides->addFile($this->talk, 'Deck', $this->world->file()), ['%max%' => 3]);
        self::assertNotFound('talk', fn (): Slides => $this->world->slides->addFile('0192d3a4-5b6c-7def-8123-456789abcdef', 'Deck', $this->world->file()));
        self::assertCount(3, $this->world->files());
        self::assertCount(3, $this->world->talkRows->slidesOf([$this->talk])[$this->talk]);
        self::assertCount(3, $this->world->listeners->heard());
    }

    /**
     * The row and the file were kept before the event: the failure of a listener takes neither away.
     */
    public function testAListenerThatFailsTakesNoFileAway(): void
    {
        $this->world->listeners->failsOn = SlidesChanged::class;

        try {
            $this->world->slides->addFile($this->talk, 'Deck', $this->world->file());
            self::fail('The listener did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        $kept = $this->world->talkRows->slidesOf([$this->talk])[$this->talk][0];
        self::assertIsResource($this->world->slides->read($kept));
    }

    public function testTheSize(): void
    {
        $slides = new TalkSlides($this->world->talkRows, $this->world->storage, $this->world->clock, maxBytes: 1048576);
        $largest = '%PDF-'.str_repeat('a', 1048571);

        self::assertSame(1048576, $slides->addFile($this->talk, 'Deck', $this->world->file($largest))->size);
        self::assertRefused(Refusal::SlidesSize, fn (): Slides => $slides->addFile($this->talk, 'Deck', $this->world->file($largest.'a')), ['%max%' => 1]);
        self::assertRefused(Refusal::SlidesSize, fn (): Slides => $slides->addFile($this->talk, 'Deck', $this->world->file('')), ['%max%' => 1]);
        self::assertRefused(Refusal::SlidesSize, fn (): Slides => $slides->addFile($this->talk, 'Deck', '/nowhere'), ['%max%' => 1]);
        self::assertRefused(Refusal::SlidesType, fn (): Slides => $slides->addFile($this->talk, 'Deck', $this->world->file('%')));
        $almostTwo = new TalkSlides($this->world->talkRows, $this->world->storage, $this->world->clock, maxBytes: 2097151);
        self::assertRefused(Refusal::SlidesSize, fn (): Slides => $almostTwo->addFile($this->talk, 'Deck', '/nowhere'), ['%max%' => 1]);
        self::assertSame(52428800, new TalkSlides($this->world->talkRows, $this->world->storage, $this->world->clock)->maxBytes);
        self::assertSame(10, $slides->perTalk);
    }

    public function testTheFileOfSlidesIsDeleted(): void
    {
        $this->world->slides->deleteFile($this->world->slides->addFile($this->talk, 'Deck', $this->world->file()));
        self::assertSame([], $this->world->files());
    }

    public function testAnInspectorThatRefuses(): void
    {
        $inspector = self::createStub(SlideInspector::class);
        $inspector->method('accepts')->willReturn(false, true);
        $slides = new TalkSlides($this->world->talkRows, $this->world->storage, $this->world->clock, null, $inspector);

        self::assertRefused(Refusal::SlidesUnsafe, fn (): Slides => $slides->addFile($this->talk, 'Deck', $this->world->file()));
        self::assertSame([], $this->world->files());
        self::assertSame('Deck', $slides->addFile($this->talk, 'Deck', $this->world->file())->label);
    }

    public function testThePublicReadsWhatIsShownToEveryoneOfAPublishedTalk(): void
    {
        $open = $this->world->slides->addAddress($this->talk, 'Open', 'https://example.org/open', SlidesAudience::Everyone);
        $kept = $this->world->slides->addAddress($this->talk, 'Kept', 'https://example.org/kept');

        self::assertSame($open->id, $this->world->slides->published($open->id)?->id);
        self::assertNull($this->world->slides->published($kept->id));
        self::assertNull($this->world->slides->published('unknown'));
        $this->world->talks->publish($this->talk, false);
        self::assertNull($this->world->slides->published($open->id));
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_talk');
        self::assertNull($this->world->slides->published($open->id));
    }

    /**
     * @param array<string, string> $entries
     */
    #[DataProvider('archives')]
    public function testTheTypeOfAnArchive(array $entries, ?SlidesType $type): void
    {
        self::assertSame($type, SlidesType::of($this->archive($entries)));
    }

    /**
     * @return iterable<string, array{array<string, string>, SlidesType|null}>
     */
    public static function archives(): iterable
    {
        yield 'PowerPoint' => [['ppt/presentation.xml' => 'x'], SlidesType::PowerPoint];
        yield 'PowerPoint with macros' => [['ppt/presentation.xml' => 'x', 'ppt/vbaProject.bin' => 'x'], null];
        yield 'macros in another case, at the root' => [['ppt/presentation.xml' => 'x', 'VBAPROJECT.BIN' => 'x'], null];
        yield 'a name that only ends like a macro' => [['ppt/presentation.xml' => 'x', 'ppt/myvbaProject.bin' => 'x', 'ppt/vbaProject.bin.xml' => 'x'], SlidesType::PowerPoint];
        yield 'OpenDocument' => [['mimetype' => self::ODP, 'content.xml' => 'x', 'Configurations2/' => '', 'docs/Basic/a.xml' => 'x'], SlidesType::OpenDocument];
        yield 'OpenDocument with an empty folder for its libraries' => [['mimetype' => self::ODP, 'Basic/' => '', 'Scripts/' => ''], SlidesType::OpenDocument];
        yield 'OpenDocument with Basic' => [['mimetype' => self::ODP, 'Basic/Standard/Module1.xml' => 'x'], null];
        yield 'OpenDocument with Python' => [['mimetype' => self::ODP, 'Scripts/python/a.py' => 'x'], null];
        yield 'a text of OpenDocument' => [['mimetype' => 'application/vnd.oasis.opendocument.text'], null];
        yield 'a template of OpenDocument' => [['mimetype' => self::ODP.'-template'], null];
        yield 'any archive' => [['a.txt' => 'x'], null];
    }

    public function testTheTypeIsThatOfTheContent(): void
    {
        self::assertSame(SlidesType::Pdf, SlidesType::of($this->world->file('%PDF-')));
        $archive = $this->archive(['ppt/presentation.xml' => str_repeat('x', 5000)]);
        self::assertNull(SlidesType::of($this->world->file(substr((string) file_get_contents($archive), 0, 60))));
        // A file that is a PDF by its head is sent as a PDF, whatever follows.
        self::assertSame(SlidesType::Pdf, SlidesType::of($this->world->file('%PDF-1.7'.file_get_contents($archive))));
        self::assertNull(@SlidesType::of($archive.'-gone'));

        foreach (['%PDF', '<html>', "PK\x03\x04", "PK\x05\x06".str_repeat("\0", 18), ' '.file_get_contents($archive)] as $other) {
            self::assertNull(SlidesType::of($this->world->file($other)), bin2hex(substr($other, 0, 8)));
        }
    }

    public function testAPresentationBehindAnotherContentIsNone(): void
    {
        $bytes = (string) file_get_contents($this->archive(['ppt/presentation.xml' => 'x']));
        $directory = (int) strpos($bytes, "PK\x01\x02");
        $end = (int) strrpos($bytes, "PK\x05\x06");
        // Both offsets count what comes first, or the archive would not open.
        $bytes = substr_replace($bytes, pack('V', 8), $directory + 42, 4);
        $path = $this->world->file('<script>'.substr_replace($bytes, pack('V', $directory + 8), $end + 16, 4));

        self::assertTrue(new ZipArchive()->open($path, ZipArchive::RDONLY));
        self::assertNull(SlidesType::of($path));
    }

    public function testAnArchiveOfTooManyEntriesIsNotRead(): void
    {
        $entries = ['ppt/presentation.xml' => 'x'];

        for ($number = 1; $number < 20000; ++$number) {
            $entries['ppt/'.$number] = '';
        }

        self::assertSame(SlidesType::PowerPoint, SlidesType::of($this->archive($entries)));
        self::assertNull(SlidesType::of($this->archive([...$entries, 'one more' => ''])));
    }

    public function testTheMimeTypes(): void
    {
        self::assertSame(['application/pdf', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', self::ODP], array_map(static fn (SlidesType $type): string => $type->mimeType(), SlidesType::cases()));
    }

    /**
     * @param array<string, string> $entries
     */
    private function archive(array $entries): string
    {
        $path = $this->world->file().'.zip';
        $archive = new ZipArchive();
        $archive->open($path, ZipArchive::CREATE);

        foreach ($entries as $name => $content) {
            str_ends_with($name, '/') ? $archive->addEmptyDir($name) : $archive->addFromString($name, $content);
            $archive->setCompressionName($name, ZipArchive::CM_STORE);
        }

        $archive->close();

        return $path;
    }
}
