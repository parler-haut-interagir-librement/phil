<?php

declare(strict_types=1);

namespace Phil\DocumentImport\Internal;

use Closure;
use Dom\DocumentType;
use Dom\XMLDocument;
use DOMException;
use Phil\DocumentImport\Exception\InvalidDocument;
use Phil\DocumentImport\Exception\LimitExceeded;
use Phil\DocumentImport\Limits;
use ZipArchive;

/**
 * The entries of a ZIP archive, listed within the limits and read when asked for — in memory where the PHP version
 * allows it —, and their XML parsed without network access nor document type.
 *
 * @internal
 */
final class Archive
{
    /**
     * @param array<string, int>    $index the position of each entry in the archive
     * @param array<string, string> $read  the entries read so far
     */
    private function __construct(
        private readonly array $index,
        private readonly ?ZipArchive $zip,
        private array $read = [],
    ) {
    }

    /**
     * What `$use` takes from the archive of the bytes given, the archive open while it reads.
     *
     * @template T
     *
     * @param Closure(self): T $use
     *
     * @return T
     *
     * @throws InvalidDocument
     * @throws LimitExceeded
     */
    public static function read(string $contents, Limits $limits, Closure $use): mixed
    {
        return Zip::read($contents, static fn (ZipArchive $zip): mixed => $use(new self(self::index($zip, $limits), $zip)), Zip::inMemory());
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->index + $this->read);
    }

    /**
     * @throws InvalidDocument
     */
    public function get(string $name): ?string
    {
        if (!isset($this->read[$name]) && $this->zip instanceof ZipArchive && isset($this->index[$name])) {
            $this->read[$name] = $this->entry($this->zip, $this->index[$name], $name);
        }

        return $this->read[$name] ?? null;
    }

    /**
     * The archive of the entries given, a flat document read as the parts of a package.
     *
     * @param array<string, string> $entries
     */
    public static function of(array $entries): self
    {
        return new self([], null, $entries);
    }

    /**
     * The parsed XML of an entry, `null` when the archive does not hold it; the namespaces of `$namespaces` read as
     * the ones they map to.
     *
     * @param array<string, string> $namespaces
     *
     * @throws InvalidDocument
     */
    public function xml(string $name, array $namespaces = []): ?XMLDocument
    {
        $xml = $this->get($name);

        if (null === $xml) {
            return null;
        }

        if ([] !== $namespaces) {
            $xml = strtr($xml, $namespaces);
        }

        if ('' === $xml) {
            throw InvalidDocument::because(\sprintf('The entry "%s" is not well-formed XML.', $name));
        }

        if (1 === preg_match('/^\s*(?:<\?[^?]*\?>\s*|<!--.*?-->\s*)*<!DOCTYPE/s', substr($xml, 0, 4096))) {
            throw InvalidDocument::because(\sprintf('The entry "%s" declares a document type, which no office document does.', $name));
        }

        $malformed = InvalidDocument::because(\sprintf('The entry "%s" is not well-formed XML.', $name));
        set_error_handler(static fn (): never => throw $malformed);

        try {
            $document = XMLDocument::createFromString($xml, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING);
        } catch (DOMException) {
            throw $malformed;
        } finally {
            restore_error_handler();
        }

        if ($document->doctype instanceof DocumentType) {
            throw InvalidDocument::because(\sprintf('The entry "%s" declares a document type, which no office document does.', $name));
        }

        return $document;
    }

    /**
     * The path a relationship or a link points to, from the folder of the entry that holds it: `/` starts from the
     * root of the archive, `..` climbs a folder.
     */
    public static function resolve(string $folder, string $target): string
    {
        $segments = [];

        foreach (explode('/', str_starts_with($target, '/') ? $target : $folder.'/'.$target) as $segment) {
            match ($segment) {
                '', '.' => null,
                '..' => array_pop($segments),
                default => $segments[] = $segment,
            };
        }

        return implode('/', $segments);
    }

    /**
     * The position of each entry of an open archive, read from its central directory: the count of entries checked
     * before any is looked at, and the names and declared sizes counted against the limits before any entry is read;
     * an entry whose bytes do not match its declared size or checksum cannot be read.
     *
     * @return array<string, int>
     *
     * @throws InvalidDocument
     * @throws LimitExceeded
     */
    private static function index(ZipArchive $zip, Limits $limits): array
    {
        if ($zip->numFiles > $limits->entries) {
            throw LimitExceeded::because(\sprintf('The archive holds more than %d entries.', $limits->entries));
        }

        $index = [];
        $total = 0;

        for ($position = 0; $position < $zip->numFiles; ++$position) {
            $stat = $zip->statIndex($position);

            if (false === $stat) {
                throw InvalidDocument::because(\sprintf('The entry %d of the archive cannot be read.', $position));
            }

            if ($stat['size'] > $limits->entryBytes) {
                throw LimitExceeded::because(\sprintf('The entry "%s" is larger than %d bytes once uncompressed.', $stat['name'], $limits->entryBytes));
            }

            // The names are kept in the index, so they take their share of the archive as the entries do.
            $total += $stat['size'] + \strlen($stat['name']);

            if ($total > $limits->totalBytes) {
                throw LimitExceeded::because(\sprintf('The archive is larger than %d bytes once uncompressed.', $limits->totalBytes));
            }

            $index[$stat['name']] = $position;
        }

        return $index;
    }

    /**
     * The bytes of an entry; the warning of the ZIP library on a corrupted entry becomes the exception of the library.
     *
     * @throws InvalidDocument
     */
    private function entry(ZipArchive $zip, int $position, string $name): string
    {
        set_error_handler(static fn (): never => throw InvalidDocument::because(\sprintf('The entry "%s" of the archive cannot be read.', $name)));

        try {
            return (string) $zip->getFromIndex($position);
        } finally {
            restore_error_handler();
        }
    }
}
