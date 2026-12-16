<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application;

use InvalidArgumentException;
use Phil\InboundMailBundle\Domain\Authentication\PublicSuffixList;
use Phil\UploadScan\ScanPolicy;

/**
 * How messages are screened: the servers whose `Authentication-Results` are trusted, what becomes of a message no
 * trusted result authenticates and of an author the sender directory does not know, the scan policy of attachments,
 * and the public suffix list DKIM and SPF align by. A DMARC failure is always rejected and an infected attachment always rejects its message.
 */
final readonly class ScreeningPolicy
{
    /**
     * @param list<string> $trustedServers the authentication service identifiers of the receiving servers
     *
     * @throws InvalidArgumentException when an unauthenticated message would be accepted
     */
    public function __construct(
        public array $trustedServers = [],
        public Action $unauthenticated = Action::Hold,
        public Action $unknownSender = Action::Hold,
        public ScanPolicy $scanPolicy = new ScanPolicy(),
        public ?PublicSuffixList $publicSuffixes = null,
    ) {
        if (Action::Accept === $unauthenticated) {
            throw new InvalidArgumentException('An unauthenticated message is held or rejected, never accepted: anyone can write any author.');
        }
    }
}
