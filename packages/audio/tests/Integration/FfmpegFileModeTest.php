<?php

declare(strict_types=1);

namespace Phil\Audio\Tests\Integration;

use Override;
use Phil\Audio\AudioFormat;
use Phil\Audio\Ffmpeg\FfmpegAudio;
use Phil\Audio\Rendition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The real ffmpeg, which opens the file reserved for it with `-y`: the rendition of each format keeps the mode 0600 of
 * the reservation, under a umask that would give 0644 to a file ffmpeg created, and over a file that was 0644. Skipped
 * where ffmpeg or ffprobe is not installed; the workflow `ffmpeg` runs it.
 */
#[CoversClass(FfmpegAudio::class)]
#[Group('ffmpeg')]
final class FfmpegFileModeTest extends TestCase
{
    private const int SAMPLE_RATE = 48_000;

    private string $directory;

    private string $source;

    private int $umask;

    #[Override]
    protected function setUp(): void
    {
        $finder = new ExecutableFinder();

        foreach (['ffmpeg', 'ffprobe'] as $program) {
            if (null === $finder->find($program)) {
                self::markTestSkipped(\sprintf('%s is not installed.', $program));
            }
        }

        $this->umask = umask(0o022);
        $this->directory = sys_get_temp_dir().'/phil-audio-ffmpeg-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
        $this->directory = (string) realpath($this->directory);
        $this->source = $this->directory.'/source.wav';
        file_put_contents($this->source, $this->wave());
    }

    #[Override]
    protected function tearDown(): void
    {
        if (!isset($this->directory)) {
            return;
        }

        umask($this->umask);
        $files = glob($this->directory.'/*');
        array_map(unlink(...), false === $files ? [] : $files);
        rmdir($this->directory);
    }

    /**
     * @return iterable<string, array{AudioFormat}>
     */
    public static function formats(): iterable
    {
        foreach (AudioFormat::cases() as $format) {
            yield $format->name => [$format];
        }
    }

    #[DataProvider('formats')]
    public function testTheRenditionIsReadableAndWritableByItsOwnerOnly(AudioFormat $format): void
    {
        $audio = new FfmpegAudio();
        $created = $this->directory.'/created.'.$format->extension();
        $replaced = $this->directory.'/replaced.'.$format->extension();
        file_put_contents($replaced, 'an older rendition');
        chmod($replaced, 0o644);

        foreach ([$created, $replaced] as $target) {
            $audio->transcode($this->source, $target, new Rendition($format));
            clearstatcache(true, $target);

            self::assertSame(0o600, fileperms($target) & 0o777, basename($target));
            self::assertGreaterThan(0, $audio->read($target)->duration, basename($target).' is a whole file ffmpeg wrote.');
        }
    }

    /**
     * Half a second of a 440 Hz tone, mono, 16-bit PCM in a RIFF container.
     */
    private function wave(): string
    {
        $samples = '';

        for ($i = 0; $i < self::SAMPLE_RATE / 2; ++$i) {
            $samples .= pack('v', (int) round(8_000 * sin(2 * \M_PI * 440 * $i / self::SAMPLE_RATE)) & 0xFFFF);
        }

        return 'RIFF'.pack('V', 36 + \strlen($samples)).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 1, 1, self::SAMPLE_RATE, self::SAMPLE_RATE * 2, 2, 16)
            .'data'.pack('V', \strlen($samples)).$samples;
    }
}
