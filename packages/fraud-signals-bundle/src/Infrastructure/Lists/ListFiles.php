<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\Lists;

use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpRangeList;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The files of the lists: read when the assessor is built, replaced whole by the command.
 *
 * A list whose file is missing reads as empty, with a warning, so that a site answers before its first download; a
 * file that is not a list is refused, as the library refuses it.
 */
final readonly class ListFiles
{
    public const int MAX_BYTES = IpRangeList::MAX_BYTES;

    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    /**
     * @param int<1, max> $maxEntries
     *
     * @throws InvalidList when the file is not a list of IP addresses and networks, or exceeds its bounds
     */
    public function ipRanges(string $signal, string $file, int $maxEntries): IpRangeList
    {
        return IpRangeList::fromText($this->read($signal, $file), $maxEntries);
    }

    /**
     * @param int<1, max> $maxEntries
     *
     * @throws InvalidList when the file is not a list of domains, or exceeds its bounds
     */
    public function domains(string $signal, string $file, int $maxEntries): DomainList
    {
        return DomainList::fromText($this->read($signal, $file), $maxEntries);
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

    private function read(string $signal, string $file): string
    {
        // One byte past the bound, so that the library refuses a file too long rather than reading it cut.
        $text = is_file($file) && is_readable($file) ? file_get_contents($file, length: self::MAX_BYTES + 1) : false;

        if (false === $text) {
            $this->logger?->warning('The list of the fraud signal {signal} is not in {file} yet: the signal finds nothing until phil:fraud-signals:fetch-lists writes it.', [
                'signal' => $signal,
                'file' => $file,
            ]);

            return '';
        }

        return $text;
    }
}
