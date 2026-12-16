<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Proof;

use Closure;
use Override;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;

/**
 * Asks the system's resolver through `dns_get_record()`, which follows CNAME records.
 *
 * The query names the host with a final dot, so that no search domain of the host is appended. `dns_get_record()`
 * blocks for as long as the system's resolver waits, which its own configuration bounds (`timeout` and `attempts` of
 * resolv.conf). Only the records the library reads, `DomainProof::MAX_RECORDS`, are kept.
 */
final readonly class DnsGetRecordTxt implements TxtRecordsInterface
{
    /** @var Closure(string, int): (array<mixed>|false) */
    private Closure $lookup;

    /**
     * @param (Closure(string, int): (array<mixed>|false))|null $lookup the records of a host and a type, or `false`
     *                                                                  when the lookup failed; `dns_get_record()` by
     *                                                                  default
     */
    public function __construct(?Closure $lookup = null)
    {
        $this->lookup = $lookup ?? $this->system(...);
    }

    #[Override]
    public function txt(string $name): array
    {
        $records = ($this->lookup)($name.'.', \DNS_TXT);

        if (false === $records) {
            throw ProofUnreachable::dns($name);
        }

        $texts = [];

        foreach (\array_slice($records, 0, DomainProof::MAX_RECORDS) as $record) {
            if (!\is_array($record)) {
                continue;
            }

            // A record longer than 255 bytes comes in several strings, which `entries` keeps apart and `txt` joins.
            $entries = $record['entries'] ?? null;

            if (\is_array($entries)) {
                $texts[] = implode('', array_filter($entries, \is_string(...)));
            } elseif (\is_string($record['txt'] ?? null)) {
                $texts[] = $record['txt'];
            }
        }

        return $texts;
    }

    /**
     * @return array<mixed>|false
     */
    private function system(string $host, int $type): array|false
    {
        // A failed lookup raises a warning as well as returning false: the warning says nothing more.
        return @dns_get_record($host, $type);
    }
}
