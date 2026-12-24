<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Anchor;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Domain\Chain\Anchor;
use Phil\AuditBundle\Domain\Contract\AnchorReader;
use Phil\AuditBundle\Domain\Contract\AnchorWriter;
use Phil\AuditBundle\Domain\Exception\UnreadableAnchors;
use RuntimeException;

/**
 * Anchors appended to a file, one JSON line each. **It is append-only only if the file lives on storage the database's
 * administrator cannot rewrite** — a mount under object lock, a WORM volume —; on the application host it is for
 * development and tests, and makes a full rewrite of the chain no harder.
 */
final readonly class JsonLinesAnchorStore implements AnchorWriter, AnchorReader
{
    public function __construct(
        private string $file,
    ) {
    }

    #[Override]
    public function write(string $segment, DateTimeImmutable $periodEnd, string $firstHash, string $headHash): void
    {
        $line = json_encode(['segment' => $segment, 'period_end' => $periodEnd->format(\DATE_ATOM), 'first_hash' => $firstHash, 'head_hash' => $headHash], \JSON_THROW_ON_ERROR)."\n";

        if (false === @file_put_contents($this->file, $line, \FILE_APPEND | \LOCK_EX)) {
            throw new RuntimeException(\sprintf('The anchor of "%s" could not be written to %s.', $segment, $this->file));
        }
    }

    /**
     * Every line is read, whatever the segment asked for: a damaged one may have been an anchor of it. An absent file
     * holds no anchor yet; an absent directory is a storage that is not mounted.
     */
    #[Override]
    public function anchors(string $segment): array
    {
        if (!file_exists($this->file) && !is_link($this->file) && is_dir(\dirname($this->file).'/.')) {
            return [];
        }

        $stream = is_dir($this->file) ? false : @fopen($this->file, 'r');

        if (false === $stream) {
            throw UnreadableAnchors::in($this->file);
        }

        // write() holds an exclusive lock: a line is never read half written.
        flock($stream, \LOCK_SH);
        $left = fstat($stream)['size'] ?? 0;
        $anchors = [];

        for ($number = 1; false !== $line = fgets($stream); ++$number) {
            $left -= \strlen($line);

            if ('' === trim($line)) {
                continue;
            }

            $anchor = $this->anchor($line) ?? throw UnreadableAnchors::atLine($this->file, $number);

            if ($segment === $anchor->segment) {
                $anchors[] = $anchor;
            }
        }

        // A read the disk fails ends the file as its last line does.
        if ($left > 0) {
            throw UnreadableAnchors::in($this->file);
        }

        return $anchors;
    }

    private function anchor(string $line): ?Anchor
    {
        $fields = json_decode($line, true);

        if (!\is_array($fields) || !\is_string($fields['segment'] ?? null) || !\is_string($fields['period_end'] ?? null) || !\is_string($fields['first_hash'] ?? null) || !\is_string($fields['head_hash'] ?? null)) {
            return null;
        }

        $end = DateTimeImmutable::createFromFormat(\DATE_ATOM, $fields['period_end']);

        // PHP moves a date that does not exist, February 30, to the next one that does.
        if (false === $end || $end->format(\DATE_ATOM) !== $fields['period_end']) {
            return null;
        }

        return new Anchor($fields['segment'], $end, $fields['first_hash'], $fields['head_hash']);
    }
}
