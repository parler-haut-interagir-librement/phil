<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain\Contract;

use Phil\SmsBundle\Domain\ConsentRecord;

/**
 * Where the changes of consent are kept, as proof: every record is added, none is changed or taken away.
 */
interface ConsentStoreInterface
{
    public function add(ConsentRecord $record): void;

    /**
     * The last record of a number, or `null` when it has none.
     *
     * @param string $phone the number in E.164
     */
    public function latest(string $phone): ?ConsentRecord;

    /**
     * Whether a record of a number has this `messageDigest`: its message was already read.
     *
     * @param string $phone the number in E.164
     */
    public function holds(string $phone, string $messageDigest): bool;

    /**
     * Every record of a number, the oldest first.
     *
     * @param string $phone the number in E.164
     *
     * @return list<ConsentRecord>
     */
    public function history(string $phone): array;
}
