<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Fixtures;

use Override;
use Phil\Migration\Contract\PendingAnnouncements;
use Phil\Migration\Release;
use RuntimeException;

/**
 * Pending announcements kept in memory, which count their uses, and break when told to.
 */
final class MemoryPendingAnnouncements implements PendingAnnouncements
{
    public bool $readingBreaks = false;

    public bool $writingBreaks = false;

    public int $uses = 0;

    public int $writes = 0;

    /**
     * @param array<string, Release> $releases
     */
    public function __construct(
        public array $releases = [],
    ) {
    }

    #[Override]
    public function all(): array
    {
        ++$this->uses;

        return $this->readingBreaks ? throw new RuntimeException('Not read.') : $this->releases;
    }

    #[Override]
    public function replace(array $releases): void
    {
        ++$this->uses;
        ++$this->writes;
        $this->releases = $this->writingBreaks ? throw new RuntimeException('Not written.') : $releases;
    }

    /**
     * @return list<string>
     */
    public function versions(): array
    {
        return array_keys($this->releases);
    }
}
