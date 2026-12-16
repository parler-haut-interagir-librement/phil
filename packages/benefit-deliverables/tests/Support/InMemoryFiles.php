<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Tests\Support;

use DateTimeImmutable;
use Override;
use Phil\BenefitDeliverables\Contract\ExportFileStore;

final class InMemoryFiles implements ExportFileStore
{
    /** @var array<string, string> */
    public array $files = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var array<string, DateTimeImmutable> when each file was last written, at `$now` */
    public array $writtenAt = [];

    /** @var list<int> the limit of each reconciliation */
    public array $limits = [];

    public function __construct(
        public DateTimeImmutable $now = new DateTimeImmutable('2026-11-20T10:00:00+00:00'),
    ) {
    }

    #[Override]
    public function write(string $id, callable $writer): void
    {
        $stream = fopen('php://memory', 'w+');
        \assert(\is_resource($stream));

        $writer($stream);
        rewind($stream);
        $this->files[$id] = (string) stream_get_contents($stream);
        $this->writtenAt[$id] = $this->now;
        fclose($stream);
    }

    #[Override]
    public function open(string $id): mixed
    {
        if (!isset($this->files[$id])) {
            return null;
        }

        $stream = fopen('php://memory', 'w+');
        \assert(\is_resource($stream));
        fwrite($stream, $this->files[$id]);
        rewind($stream);

        return $stream;
    }

    #[Override]
    public function delete(string $id): void
    {
        $this->deleted[] = $id;
        unset($this->files[$id], $this->writtenAt[$id]);
    }

    #[Override]
    public function eraseWrittenBefore(DateTimeImmutable $before, int $limit): array
    {
        $this->limits[] = $limit;
        $old = array_keys(array_filter($this->writtenAt, static fn (DateTimeImmutable $at): bool => $at < $before));
        $erased = \array_slice(array_map(strval(...), $old), 0, $limit);

        foreach ($erased as $id) {
            $this->delete($id);
        }

        return $erased;
    }
}
