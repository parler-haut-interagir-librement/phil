<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Filesystem;

use Closure;
use DateTimeImmutable;
use Generator;
use Override;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Infrastructure\Filesystem\EncryptedExportArchive;
use Phil\PrivacyBundle\Infrastructure\Filesystem\SealedStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;

/**
 * An export written and read piece by piece. A chunk of the file is its length on four bytes and 17 bytes more than what
 * it holds, after 32 bytes of magic and header.
 */
#[CoversClass(EncryptedExportArchive::class)]
#[CoversClass(SealedStream::class)]
final class StreamedExportTest extends TestCase
{
    private const string A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const string B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private const int START = 32;

    private const int FULL = 4 + SealedStream::CHUNK + 17;

    private string $directory;

    private EncryptedExportArchive $archive;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-privacy-stream-'.bin2hex(random_bytes(4));
        $this->archive = new EncryptedExportArchive($this->directory, 'secret', new MockClock('2026-01-15T00:00:00Z'));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    /**
     * @return iterable<string, array{list<string>, list<int>}> the pieces, and the lengths of the chunks they make
     */
    public static function contents(): iterable
    {
        $chunk = SealedStream::CHUNK;

        yield 'nothing' => [[], [0]];
        yield 'an empty piece' => [[''], [0]];
        yield 'small pieces' => [['a', '', 'bc'], [3]];
        yield 'exactly one chunk' => [[str_repeat('a', $chunk)], [$chunk]];
        yield 'one byte more' => [[str_repeat('a', $chunk).'b'], [$chunk, 1]];
        yield 'one byte more in a piece of its own' => [[str_repeat('a', $chunk), 'b'], [$chunk, 1]];
        yield 'several chunks in one piece' => [[random_bytes(2 * $chunk + 5), 'end'], [$chunk, $chunk, 8]];
    }

    /**
     * @param list<string> $pieces
     * @param list<int>    $chunks
     */
    #[DataProvider('contents')]
    public function testAnExportComesBackInChunksWhateverItsPieces(array $pieces, array $chunks): void
    {
        $this->write($pieces);

        $read = [...$this->archive->read(self::A) ?? self::fail('The export is there.')];

        self::assertSame($chunks, array_map(strlen(...), $read));
        self::assertSame(implode('', $pieces), implode('', $read));
        self::assertSame(implode('', $pieces), $this->archive->get(self::A));
        self::assertSame(self::START + array_sum($chunks) + 21 * \count($chunks), filesize($this->path()));
        self::assertStringStartsWith("PHILEXP\x01", (string) file_get_contents($this->path()));
    }

    public function testAnExportSealedWholeIsReadAsOnePiece(): void
    {
        $this->archive->put(self::A, 'x', new DateTimeImmutable('2026-02-01T00:00:00Z'));

        self::assertSame(['x'], $this->archive->read(self::A));
    }

    /**
     * @return iterable<string, array{Closure(string): string}>
     */
    public static function damages(): iterable
    {
        yield 'cut in its header' => [static fn (string $file): string => substr($file, 0, self::START - 1)];
        yield 'cut after its header' => [static fn (string $file): string => substr($file, 0, self::START)];
        yield 'cut in a length' => [static fn (string $file): string => substr($file, 0, self::START + self::FULL + 3)];
        yield 'cut in a chunk' => [static fn (string $file): string => substr($file, 0, -1)];
        yield 'its last chunk removed' => [static fn (string $file): string => substr($file, 0, self::START + 2 * self::FULL)];
        yield 'its first chunk removed' => [static fn (string $file): string => substr($file, 0, self::START).substr($file, self::START + self::FULL)];
        yield 'two chunks swapped' => [static fn (string $file): string => substr($file, 0, self::START).substr($file, self::START + self::FULL, self::FULL).substr($file, self::START, self::FULL).substr($file, self::START + 2 * self::FULL)];
        yield 'a byte altered in the last chunk' => [static fn (string $file): string => substr($file, 0, -1).\chr(\ord(substr($file, -1)[0]) ^ 1)];
        yield 'an empty chunk' => [static fn (string $file): string => substr($file, 0, self::START).pack('N', 0).substr($file, self::START)];
        yield 'a length past the largest chunk' => [static fn (string $file): string => substr($file, 0, self::START).pack('N', SealedStream::CHUNK + 18).substr($file, self::START + 4)];
        yield 'something after its end' => [static fn (string $file): string => $file.'a'];
    }

    /**
     * @param Closure(string): string $damage
     */
    #[DataProvider('damages')]
    public function testAnExportDamagedAnywhereIsAbsentBeforeItsFirstPiece(Closure $damage): void
    {
        $this->write([str_repeat('a', 2 * SealedStream::CHUNK), 'end']);
        file_put_contents($this->path(), $damage((string) file_get_contents($this->path())));

        self::assertNull($this->archive->read(self::A));
        self::assertNull($this->archive->get(self::A));
    }

    public function testAnExportOpensUnderItsOwnReferenceAndSecretOnly(): void
    {
        $this->write(['x']);
        copy($this->path(), $this->directory.'/'.self::B.'.1769904000.export');

        self::assertNull($this->archive->read(self::B), 'A file given the reference of someone else is not theirs.');
        self::assertNull(new EncryptedExportArchive($this->directory, 'other', new MockClock('2026-01-15T00:00:00Z'))->read(self::A));
    }

    public function testAnExportAlteredOnceItsReadingBeganStopsThere(): void
    {
        $this->write([str_repeat('a', SealedStream::CHUNK), 'end']);
        $pieces = $this->archive->read(self::A);
        self::assertInstanceOf(Generator::class, $pieces);
        file_put_contents($this->path(), 'cut');

        $this->expectException(InvalidPrivacyValue::class);
        $this->expectExceptionMessageIsOrContains('The export cannot be opened');

        $pieces->current();
    }

    public function testPiecesThatEndInAnExceptionLeaveTheExportThatWasThere(): void
    {
        $this->write(['first']);

        try {
            $this->archive->write(self::A, (static function (): Generator {
                yield str_repeat('a', 2 * SealedStream::CHUNK);

                throw new RuntimeException('A module fails.');
            })(), new DateTimeImmutable('2026-02-01T00:00:00Z'));
            self::fail('The failure must be seen.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A module fails.', $runtimeException->getMessage());
        }

        self::assertSame('first', $this->archive->get(self::A));
        self::assertSame(['.', '..', basename($this->path())], scandir($this->directory));
    }

    public function testAnExportOfAnyLengthPassesThroughAFixedAmountOfMemory(): void
    {
        $piece = str_repeat('a', SealedStream::CHUNK);
        $pieces = static function () use ($piece): Generator {
            for ($i = 0; $i < 256; ++$i) {
                yield $piece;
            }
        };
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $this->archive->write(self::A, $pieces(), new DateTimeImmutable('2026-02-01T00:00:00Z'));
        $length = 0;

        foreach ($this->archive->read(self::A) ?? [] as $chunk) {
            $length += \strlen($chunk);
        }

        self::assertSame(256 * SealedStream::CHUNK, $length);
        self::assertLessThan(2_000_000, memory_get_peak_usage() - $before, 'Sixteen megabytes were written and read.');
    }

    public function testAReferenceHasAShape(): void
    {
        foreach ([fn (): ?iterable => $this->archive->read('../x'), fn () => $this->archive->write('../x', [], new DateTimeImmutable())] as $call) {
            try {
                $call();
                self::fail('A malformed reference must not pass.');
            } catch (InvalidPrivacyValue $invalidPrivacyValue) {
                self::assertStringContainsString('export reference', $invalidPrivacyValue->getMessage());
            }
        }

        self::assertDirectoryDoesNotExist($this->directory);
    }

    public function testAPurgeRemovesTheTemporaryFilesADayOldAndDoesNotCountThem(): void
    {
        $this->write(['x']);
        $now = new DateTimeImmutable('2026-01-20T00:00:00Z');
        [$old, $recent] = [$this->directory.'/.phil-export-old', $this->directory.'/.phil-export-new'];
        touch($old, $now->getTimestamp() - 86400);
        touch($recent, $now->getTimestamp() - 86399);

        self::assertSame(0, $this->archive->purgeExpired($now));
        self::assertFileDoesNotExist($old);
        self::assertFileExists($recent);
        self::assertSame('x', $this->archive->get(self::A));
    }

    /**
     * @param list<string> $pieces
     */
    private function write(array $pieces): void
    {
        $this->archive->write(self::A, $pieces, new DateTimeImmutable('2026-02-01T00:00:00Z'));
    }

    private function path(): string
    {
        return $this->directory.'/'.self::A.'.1769904000.export';
    }
}
