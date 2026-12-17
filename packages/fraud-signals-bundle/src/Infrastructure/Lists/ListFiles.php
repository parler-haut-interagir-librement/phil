<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\Lists;

use Closure;
use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpRangeList;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The files of the lists: read again when a file changes, replaced whole by the command.
 *
 * A list is analysed once per version of its file, its modification time, size and inode: the worker keeps the list
 * it read, and the cache pool, `cache.system` in an application, keeps it for the other workers and requests. A file
 * the command replaces is read at the next submission, without restarting the workers.
 *
 * A list whose file is missing reads as empty, with a warning once per worker, so that a site answers before its
 * first download; a file that is not a list is refused, as the library refuses it, and read again at each submission
 * until it is fixed.
 */
final class ListFiles
{
    public const int MAX_BYTES = IpRangeList::MAX_BYTES;

    private const string KEY_PREFIX = 'phil_fraud_signals.list.';

    /** @var array<string, array{?string, IpRangeList|DomainList}> by kind, file and bound: the version this worker read, and its list */
    private array $read = [];

    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private readonly ?CacheItemPoolInterface $cache = null,
    ) {
    }

    /**
     * @param int<1, max> $maxEntries
     *
     * @throws InvalidList when the file is not a list of IP addresses and networks, or exceeds its bounds
     */
    public function ipRanges(string $signal, string $file, int $maxEntries): IpRangeList
    {
        $list = $this->current($signal, $file, $maxEntries, IpRangeList::class);
        \assert($list instanceof IpRangeList);

        return $list;
    }

    /**
     * @param int<1, max> $maxEntries
     *
     * @throws InvalidList when the file is not a list of domains, or exceeds its bounds
     */
    public function domains(string $signal, string $file, int $maxEntries): DomainList
    {
        $list = $this->current($signal, $file, $maxEntries, DomainList::class);
        \assert($list instanceof DomainList);

        return $list;
    }

    /**
     * Replaces the file by the text, through a file of the same directory renamed over it: a worker that reads the
     * list meanwhile reads the old one or the new one, never half of it.
     *
     * @throws IOException when the directory or the file cannot be written
     */
    public function write(string $file, string $text): void
    {
        new Filesystem()->dumpFile($file, $text);
    }

    /**
     * @param int<1, max>                                        $maxEntries
     * @param class-string<IpRangeList>|class-string<DomainList> $kind
     *
     * @throws InvalidList
     */
    private function current(string $signal, string $file, int $maxEntries, string $kind): IpRangeList|DomainList
    {
        $parse = static fn (string $text): IpRangeList|DomainList => IpRangeList::class === $kind
            ? IpRangeList::fromText($text, $maxEntries)
            : DomainList::fromText($text, $maxEntries);
        $version = $this->version($file);
        // Encoded: a path need not be UTF-8, which JSON requires.
        $path = rawurlencode($file);
        $memo = json_encode([$kind, $path, $maxEntries], \JSON_THROW_ON_ERROR);

        if (isset($this->read[$memo]) && $this->read[$memo][0] === $version) {
            return $this->read[$memo][1];
        }

        $cacheKey = hash('xxh128', json_encode([$path, $maxEntries, $version], \JSON_THROW_ON_ERROR));
        $list = null === $version ? null : $this->cached($cacheKey, $kind, fn (): IpRangeList|DomainList|null => $this->parsed($file, $parse));

        if (null === $list) {
            $this->logger?->warning('The list of the fraud signal {signal} is not in {file} yet: the signal finds nothing until phil:fraud-signals:fetch-lists writes it.', [
                'signal' => $signal,
                'file' => $file,
            ]);
            // Kept as missing, so that the warning is said once, until the file is written.
            $version = null;
            $list = $parse('');
        }

        $this->read[$memo] = [$version, $list];

        return $list;
    }

    /**
     * What tells two contents of the file apart without reading it: the command renames a new file over the old one,
     * which changes the inode even within the same second; an application that writes the file in place changes its
     * time or its size. The cache of `stat()` is cleared first, since another process writes the file.
     */
    private function version(string $file): ?string
    {
        clearstatcache(true, $file);

        if (!is_file($file) || !is_readable($file)) {
            return null;
        }

        $stat = stat($file);

        return false === $stat ? null : implode('-', [$stat['mtime'], $stat['size'], $stat['ino']]);
    }

    /**
     * @param class-string<IpRangeList>|class-string<DomainList> $kind
     * @param Closure(): (IpRangeList|DomainList|null)           $read
     *
     * @throws InvalidList
     */
    private function cached(string $key, string $kind, Closure $read): IpRangeList|DomainList|null
    {
        if (!$this->cache instanceof CacheItemPoolInterface) {
            return $read();
        }

        $item = $this->cache->getItem(self::KEY_PREFIX.$key);
        $cached = $item->isHit() ? $item->get() : null;

        if ($cached instanceof $kind) {
            return $cached;
        }

        $list = $read();

        if (null !== $list) {
            $this->cache->save($item->set($list));
        }

        return $list;
    }

    /**
     * @param Closure(string): (IpRangeList|DomainList) $parse
     *
     * @throws InvalidList
     */
    private function parsed(string $file, Closure $parse): IpRangeList|DomainList|null
    {
        // One byte past the bound, so that the library refuses a file too long rather than reading it cut.
        $text = file_get_contents($file, length: self::MAX_BYTES + 1);

        return false === $text ? null : $parse($text);
    }
}
