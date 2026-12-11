<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Closure;
use Phil\Backup\Exception\BackupFailed;

/**
 * The manifest that ends a media archive, `.phil-manifest`: a header line, then one line per file listed when the
 * archive was written, in the order written — `file <SHA-256> <path>` for a file archived, `vanished <path>` for one
 * removed after its directory was listed, before it could be read, the path of a directory ending with a slash. A path escapes `%`, line feed and carriage return
 * as `%25`, `%0A` and `%0D`, as BagIt manifests do, so that one line holds one path whatever its bytes.
 *
 * Written, it waits in a temporary stream that spills to a file past 2 MiB; read, it is compared line by line with
 * the digests of the files read, so that neither side holds more than one line and a digest per path.
 *
 * @internal
 */
final class MediaManifest
{
    public const string NAME = '.phil-manifest';

    private const string HEADER = 'phil-media-manifest 1';

    /**
     * `file `, a SHA-256 in hexadecimal, a space, and the longest ustar path, 256 bytes of which 255 are escaped in
     * three and one is the slash between prefix and name.
     */
    private const int LONGEST_LINE = 836;

    private const array ESCAPES = ['%' => '%25', "\n" => '%0A', "\r" => '%0D'];

    /**
     * The most mismatches a refusal names; the rest are counted.
     */
    private const int NAMED_MISMATCHES = 10;

    private int $files = 0;

    /** @var list<string> */
    private array $vanished = [];

    /**
     * @param resource $stream
     */
    private function __construct(
        private $stream,
    ) {
    }

    public static function create(): self
    {
        $stream = self::temporaryStream();
        fwrite($stream, self::HEADER."\n");

        return new self($stream);
    }

    /**
     * The key of a path among the digests compared: 16 bytes, whatever the length of the path.
     */
    public static function key(string $path): string
    {
        return hash('xxh128', $path, true);
    }

    /**
     * Lists the file archived under the path with its SHA-256, or, without one, as removed before it could be read.
     */
    public function add(string $path, ?string $digest): void
    {
        if (null === $digest) {
            $this->vanished[] = $path;
            fwrite($this->stream, 'vanished '.strtr($path, self::ESCAPES)."\n");
        } else {
            ++$this->files;
            fwrite($this->stream, 'file '.$digest.' '.strtr($path, self::ESCAPES)."\n");
        }
    }

    /**
     * Adds the manifest to the archive as its entry, and gives back the inventory it lists.
     */
    public function addTo(TarWriter $writer): MediaInventory
    {
        rewind($this->stream);
        $writer->addStream(self::NAME, $this->stream, self::NAME, 0o600, 0);

        return new MediaInventory($this->files, $this->vanished);
    }

    /**
     * Reads the manifest through the copy function of its entry against the SHA-256 of each file read, by the key of
     * its path, marking each path it lists with true, and gives back what does not match it and the paths it says
     * vanished; the files it does not list are those left unmarked.
     *
     * @param Closure(resource): void    $copy
     * @param array<string, string|true> $digests
     *
     * @return array{list<string>, list<string>}
     */
    public static function compare(string $archive, Closure $copy, array &$digests): array
    {
        $manifest = self::temporaryStream();
        $copy($manifest);
        rewind($manifest);

        if (self::HEADER !== self::line($archive, $manifest)) {
            throw self::damaged($archive);
        }

        $mismatches = [];
        $vanished = [];

        while (false !== ($line = self::line($archive, $manifest))) {
            if (1 !== preg_match('/^(?:file ([0-9a-f]{64})|vanished) (.+)$/Ds', $line, $match)) {
                throw self::damaged($archive);
            }

            $path = strtr($match[2], array_flip(self::ESCAPES));
            $key = self::key($path);
            $held = $digests[$key] ?? null;
            $digests[$key] = true;

            $mismatch = match (true) {
                true === $held => '%s is listed twice in the manifest',
                '' === $match[1] => null === $held ? null : '%s is in the archive, though its manifest says it vanished',
                null === $held => '%s is missing from the archive',
                $held !== $match[1] => '%s differs from its manifest',
                default => null,
            };

            if (null !== $mismatch) {
                $mismatches[] = \sprintf($mismatch, $path);
            } elseif ('' === $match[1]) {
                $vanished[] = $path;
            }
        }

        return [$mismatches, $vanished];
    }

    /**
     * The refusal of an archive that does not match its manifest, naming the first mismatches and counting the rest.
     *
     * @param non-empty-list<string> $mismatches
     */
    public static function mismatch(string $archive, array $mismatches): BackupFailed
    {
        $more = \count($mismatches) - self::NAMED_MISMATCHES;

        return BackupFailed::because(\sprintf(
            'The media archive %s does not match its manifest: %s%s.',
            $archive,
            implode('; ', \array_slice($mismatches, 0, self::NAMED_MISMATCHES)),
            $more > 0 ? \sprintf('; and %d more', $more) : '',
        ));
    }

    /**
     * The refusal of an archive without a manifest where one is required.
     */
    public static function required(string $archive): BackupFailed
    {
        return BackupFailed::because(\sprintf('The media archive %s holds no manifest: written by an earlier release, it cannot show that no file was replaced or removed, and this configuration requires one.', $archive));
    }

    /**
     * The next line of the manifest, false at its end; a line longer than any the format holds is refused before it
     * is read whole.
     *
     * @param resource $manifest
     *
     * @phpstan-impure
     */
    private static function line(string $archive, $manifest): string|false
    {
        $line = stream_get_line($manifest, self::LONGEST_LINE + 1, "\n");

        return false !== $line && \strlen($line) > self::LONGEST_LINE ? throw self::damaged($archive) : $line;
    }

    private static function damaged(string $archive): BackupFailed
    {
        return BackupFailed::because(\sprintf('The manifest of the media archive %s is damaged.', $archive));
    }

    /**
     * @return resource
     */
    private static function temporaryStream()
    {
        $stream = fopen('php://temp', 'w+');

        return false === $stream ? throw BackupFailed::because('No temporary stream can hold the media manifest.') : $stream;
    }
}
