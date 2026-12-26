<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\Audio\AudioFormat;
use Phil\Audio\AudioMetadata;
use Phil\Audio\Contract\MetadataReader;
use Phil\Audio\Exception\AudioException;
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Infrastructure\Audio\FilesystemAudioStorage;
use Phil\PodcastBundle\Tests\Unit\Fixture\Audio;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

#[CoversClass(EpisodeAudio::class)]
#[CoversClass(FilesystemAudioStorage::class)]
final class EpisodeAudioTest extends WorldTestCase
{
    /**
     * @return iterable<string, array{string, AudioFormat, string}>
     */
    public static function files(): iterable
    {
        yield 'MP3 with a tag' => [Audio::mp3(), AudioFormat::Mp3, 'mp3'];
        yield 'MP3 without a tag' => [Audio::mp3(false), AudioFormat::Mp3, 'mp3'];
        yield 'MPEG-4, audio' => [Audio::mp4(), AudioFormat::Aac, 'm4a'];
        yield 'MPEG-4, isom' => [Audio::mp4('isom'), AudioFormat::Aac, 'm4a'];
        yield 'MPEG-4, mp42' => [Audio::mp4('mp42'), AudioFormat::Aac, 'm4a'];
    }

    #[DataProvider('files')]
    public function testAFileIsKeptByWhatItHolds(string $content, AudioFormat $format, string $extension): void
    {
        $id = $this->draft();
        $this->world->clock->modify('+1 hour');
        $this->world->audio->keep(strtoupper($id), $this->world->file($content), 5000);

        $audio = $this->world->afresh(fn (): ?Episode => $this->world->episodes->get($id));

        self::assertSame([$format, \strlen($content), 5000, null], [$audio?->audio()?->format, $audio?->audio()?->bytes, $audio?->audio()?->duration, $audio?->audio()?->url]);
        self::assertEquals(new DateTimeImmutable('2027-03-20 13:00 UTC'), $audio?->updatedAt());
        $this->assertInstanceOf(Episode::class, $audio);
        $key = (string) $audio->audio()?->key;
        self::assertMatchesRegularExpression('#^'.$id.'/[0-9a-f-]{36}\.'.$extension.'$#', $key);
        self::assertSame([$key], $this->world->kept());
        self::assertSame($content, file_get_contents((string) $this->world->storage->path($key)));
    }

    public function testAFileOfAnotherTypeIsRefused(): void
    {
        $id = $this->draft();

        foreach ([Audio::png(), 'text', 'a', "OggS\x00\x02".str_repeat("\x00", 22)."OpusHead\x01"] as $content) {
            self::assertRefused(Refusal::AudioType, fn (): Episode => $this->world->audio->keep($id, $this->world->file($content), 5000));
        }

        self::assertSame([], $this->world->kept());
    }

    public function testTheSizeIsBounded(): void
    {
        $content = Audio::mp3().str_repeat("\x00", 1_048_576);
        $this->enter(new World(maxBytes: \strlen($content)));
        $id = $this->draft();
        self::assertSame(\strlen($content), $this->world->audio->keep($id, $this->world->file($content), 5000)->audio()?->bytes);

        foreach ([$content.'a', ''] as $refused) {
            self::assertRefused(Refusal::AudioSize, fn (): Episode => $this->world->audio->keep($id, $this->world->file($refused), 5000), ['%max%' => 1]);
        }

        self::assertRefused(Refusal::AudioSize, fn (): Episode => $this->world->audio->keep($id, $this->world->directory.'/none', 5000), ['%max%' => 1]);
        self::assertRefused(Refusal::AudioSize, fn (): Episode => $this->world->audio->keep($id, $this->world->directory, 5000), ['%max%' => 1]);

        foreach ([1_048_576 => 1, 2_097_151 => 1, 2_097_152 => 2] as $bytes => $megabytes) {
            $this->enter(new World(maxBytes: $bytes));
            self::assertRefused(Refusal::AudioSize, fn (): Episode => $this->world->audio->keep($this->draft(), $this->world->directory, 5000), ['%max%' => $megabytes]);
        }
    }

    public function testTheDurationIsReadFromTheFile(): void
    {
        $id = $this->draft();
        self::assertRefused(Refusal::AudioDuration, fn (): Episode => $this->world->audio->keep($id, $this->world->file(Audio::mp3())));

        $this->enter(new World(metadata: $this->reader(static fn (): AudioMetadata => new AudioMetadata(61_000, 'mp3'))));
        self::assertSame(61_000, $this->world->audio->keep($this->draft(), $this->world->file(Audio::mp3()))->audio()?->duration);
        self::assertSame(5, $this->world->audio->keep($this->draft('two'), $this->world->file(Audio::mp3()), 5)->audio()?->duration);

        $this->enter(new World(metadata: $this->reader(static fn (): AudioMetadata => new AudioMetadata(null, 'mp3'))));
        self::assertRefused(Refusal::AudioDuration, fn (): Episode => $this->world->audio->keep($this->draft(), $this->world->file(Audio::mp3())));

        $unreadable = new class('unreadable') extends RuntimeException implements AudioException {};
        $this->enter(new World(metadata: $this->reader(static fn (): never => throw $unreadable)));
        $id = $this->draft();
        self::assertSame($unreadable, self::assertRefused(Refusal::AudioDuration, fn (): Episode => $this->world->audio->keep($id, $this->world->file(Audio::mp3())))->getPrevious());
        self::assertSame([], $this->world->kept());
    }

    public function testTheFileReplacedIsDeleted(): void
    {
        $id = $this->draft();
        $first = $this->world->audio->keep($id, $this->world->file(Audio::mp3()), 5000)->audio()?->key;
        $second = $this->world->audio->keep($id, $this->world->file(Audio::mp4()), 5000)->audio()?->key;
        self::assertNotSame($first, $second);
        self::assertSame([$second], $this->world->kept());

        $linked = $this->world->audio->link($id, 'https://CDN.example/a.mp3', AudioFormat::Mp3, 7, 8)->audio();
        self::assertSame(['https://cdn.example/a.mp3', AudioFormat::Mp3, 7, 8, null], [$linked?->url, $linked?->format, $linked?->bytes, $linked?->duration, $linked?->key]);
        self::assertSame([], $this->world->kept());
        self::assertSame([], glob($this->world->directory.'/audio/*'), 'its directory goes with the last file');
    }

    /**
     * The episode is loaded, then removed by another request while the file is copied.
     */
    public function testAFileIsNotLeftBehindWhenItsEpisodeIsGone(): void
    {
        $id = $this->draft();
        $this->world->entityManager->getConnection()->delete(Episode::TABLE, ['id' => $id]);

        try {
            $this->world->audio->keep($id, $this->world->file(Audio::mp3()), 5000);
            self::fail('The episode was found.');
        } catch (NotFound $notFound) {
            self::assertSame('No such episode.', $notFound->getMessage());
        }

        self::assertSame([], $this->world->kept());
        $this->world->entityManager->clear();
        $this->expectExceptionObject(NotFound::of('episode'));
        $this->world->audio->keep($id, '/none', 5000);
    }

    private function draft(string $slug = 'one'): string
    {
        return $this->world->episodes->add($this->world->podcast()->id, $slug, new EpisodeDetails('One'))->id;
    }

    /**
     * @param callable(): AudioMetadata $read
     */
    private function reader(callable $read): MetadataReader
    {
        $reader = self::createStub(MetadataReader::class);
        $reader->method('read')->willReturnCallback($read);

        return $reader;
    }
}
