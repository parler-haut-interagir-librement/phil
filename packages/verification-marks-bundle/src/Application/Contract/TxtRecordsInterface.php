<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Contract;

use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;

/**
 * The TXT records of a DNS name, read when a domain is proven and when it is checked again.
 */
interface TxtRecordsInterface
{
    /**
     * Each record's strings joined into one, as `DomainProof::isFoundIn()` takes them; an empty list when the name holds
     * none.
     *
     * @param string $name the name in its ASCII form, without its final dot
     *
     * @return list<string>
     *
     * @throws ProofUnreachable when the lookup failed: the name may hold records nobody could read
     */
    public function txt(string $name): array;
}
