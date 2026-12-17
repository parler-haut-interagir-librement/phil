<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Domain\Chain;

use Phil\Ddd\Exception\InvalidValue;

/**
 * The unit of work a row belongs to, as its payload names it: the member {@see self::FIELD} of a payload that is a
 * JSON object, when it is a string of 1 to 64 letters, digits, ".", "_", ":" or "-". The payload keeps it inside the
 * row hash; the table only indexes it, in a column the database derives from the payload. A payload in another
 * encoding names no transaction.
 */
final class Transaction
{
    public const string FIELD = 'transaction_id';

    /** Characters no JSON encoder escapes: the database reads the member as it is written. */
    public const string PATTERN = '/^[A-Za-z0-9._:-]{1,64}$/D';

    private function __construct()
    {
    }

    /**
     * @throws InvalidValue when the identifier does not match {@see self::PATTERN}
     */
    public static function assert(string $transaction): void
    {
        if (!self::isValid($transaction)) {
            throw InvalidValue::because(\sprintf('A transaction is 1 to 64 letters, digits, ".", "_", ":" or "-"; "%s" is not.', $transaction));
        }
    }

    public static function isValid(string $transaction): bool
    {
        return 1 === preg_match(self::PATTERN, $transaction);
    }

    /**
     * The transaction the row's payload names; `null` when it names none.
     */
    public static function of(AuditRow $row): ?string
    {
        $payload = json_decode($row->payload, true);
        $transaction = \is_array($payload) ? $payload[self::FIELD] ?? null : null;

        return \is_string($transaction) && self::isValid($transaction) ? $transaction : null;
    }
}
