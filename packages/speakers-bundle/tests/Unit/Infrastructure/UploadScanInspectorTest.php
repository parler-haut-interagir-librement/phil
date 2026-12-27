<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure;

use Phil\SpeakersBundle\Infrastructure\Scan\UploadScanInspector;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use Phil\UploadScan\FakeScanner;
use Phil\UploadScan\OnScanError;
use Phil\UploadScan\ScanPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UploadScanInspector::class)]
final class UploadScanInspectorTest extends TestCase
{
    public function testAFileIsKeptAsThePolicySays(): void
    {
        $world = World::inMemory();
        $clean = $world->file();
        $infected = $world->file("%PDF-1.7\n".FakeScanner::eicar());
        $down = new FakeScanner(error: 'No engine.');

        self::assertSame([true, false, false, true], [
            new UploadScanInspector(new FakeScanner())->accepts($clean),
            new UploadScanInspector(new FakeScanner())->accepts($infected),
            new UploadScanInspector($down)->accepts($clean),
            new UploadScanInspector($down, new ScanPolicy(OnScanError::AcceptAndFlag))->accepts($clean),
        ]);
        $world->removeFiles();
    }
}
