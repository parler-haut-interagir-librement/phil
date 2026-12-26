<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Identifier;

/**
 * The reason of a correction, as the ledger keeps it.
 *
 * @internal
 */
final class Reason
{
    private function __construct()
    {
    }

    /**
     * A line break of a form, which a browser counts as one character and sends as two, becomes one again.
     *
     * @throws InvalidReputation when the reason is blank, too long, or holds a control character other than a tab or a
     *                           line break: PostgreSQL stores no NUL byte
     */
    public static function read(string $reason): string
    {
        $reason = str_replace("\r\n", "\n", $reason);

        if (1 === preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $reason)) {
            throw InvalidReputation::because('A reason holds no control character but tabs and line breaks.');
        }

        return Identifier::reason($reason);
    }
}
