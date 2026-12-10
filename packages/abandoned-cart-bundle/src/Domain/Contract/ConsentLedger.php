<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\EmailAddress;

/**
 * Where the changes of consent are kept, as proof: every record is added, none is changed. A history goes only once
 * its consent was withdrawn longer ago than the prescription.
 */
interface ConsentLedger
{
    public function add(ConsentRecord $record): void;

    /**
     * Deletes every record of an address; an address without records is left as it is.
     */
    public function forget(EmailAddress $address): void;

    /**
     * The addresses whose last record is a withdrawal made before `$before`, `$limit` at most, the oldest withdrawal
     * first.
     *
     * @return list<EmailAddress>
     */
    public function withdrawnBefore(DateTimeImmutable $before, int $limit): array;

    /**
     * The last record of an address, or `null` when it has none.
     */
    public function latest(EmailAddress $address): ?ConsentRecord;

    /**
     * Every record of an address, the oldest first.
     *
     * @return list<ConsentRecord>
     */
    public function history(EmailAddress $address): array;
}
