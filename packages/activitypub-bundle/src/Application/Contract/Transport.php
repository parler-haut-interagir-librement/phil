<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Contract;

use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The POST of a signed activity to an inbox.
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     *
     * @return int the status of the answer
     *
     * @throws RemoteUnreachable when the server does not answer
     */
    public function post(Address $inbox, array $headers, string $body): int;
}
