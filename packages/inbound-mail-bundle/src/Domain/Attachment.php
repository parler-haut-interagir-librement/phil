<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

use Phil\MimeReader\Part;
use Phil\UploadScan\Decision;
use Phil\UploadScan\ScanResult;

/**
 * An attachment of a received message, with the result of its scan and the decision of the scan policy. Its body is
 * read from the part, decoded on demand: `$attachment->part->stream()`. An attachment of a forwarded message says the
 * messages it came through.
 */
final readonly class Attachment
{
    /**
     * @param list<ForwardedMessage> $provenance the forwarded messages that hold it, the outermost first; empty when the
     *                                           message itself holds it
     */
    public function __construct(
        public Part $part,
        public string $filename,
        public string $type,
        public ScanResult $scan,
        public Decision $decision,
        public array $provenance = [],
    ) {
    }

    /**
     * Whether the scan policy keeps it: clean, or not scanned and accepted flagged.
     */
    public function kept(): bool
    {
        return $this->decision->keeps();
    }
}
