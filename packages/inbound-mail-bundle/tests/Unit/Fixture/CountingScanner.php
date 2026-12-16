<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

use Override;
use Phil\UploadScan\Contract\Scanner;
use Phil\UploadScan\FakeScanner;
use Phil\UploadScan\ScanResult;

/**
 * A fake scanner that counts the files it scans and checks each stream is open.
 */
final class CountingScanner implements Scanner
{
    public int $scans = 0;

    /**
     * @var list<mixed>
     */
    public array $streams = [];

    public function __construct(
        private readonly Scanner $scanner = new FakeScanner(),
    ) {
    }

    #[Override]
    public function scanStream(mixed $stream): ScanResult
    {
        ++$this->scans;
        $this->streams[] = $stream;

        return $this->scanner->scanStream($stream);
    }

    #[Override]
    public function scanPath(string $path): ScanResult
    {
        ++$this->scans;

        return $this->scanner->scanPath($path);
    }
}
