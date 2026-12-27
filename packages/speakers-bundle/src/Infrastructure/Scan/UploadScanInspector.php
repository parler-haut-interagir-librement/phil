<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Scan;

use Override;
use Phil\SpeakersBundle\Application\Contract\SlideInspector;
use Phil\UploadScan\Contract\Scanner;
use Phil\UploadScan\ScanPolicy;

/**
 * Has the slides scanned by the antivirus of `phil/upload-scan` before they are kept. A file that could not be scanned
 * is accepted or refused as the policy of the application says.
 */
final readonly class UploadScanInspector implements SlideInspector
{
    public function __construct(
        private Scanner $scanner,
        private ScanPolicy $policy = new ScanPolicy(),
    ) {
    }

    #[Override]
    public function accepts(string $path): bool
    {
        return $this->policy->decide($this->scanner->scanPath($path))->keeps();
    }
}
