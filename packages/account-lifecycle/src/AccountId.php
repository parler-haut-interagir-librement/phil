<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use Phil\AccountLifecycle\Exception\InvalidAccount;

/**
 * The rules of an account identifier: 1 to 255 bytes, without a control character.
 *
 * @internal
 */
final class AccountId
{
    public const int MAX_LENGTH = 255;

    public static function check(string $id): string
    {
        if ('' === $id || \strlen($id) > self::MAX_LENGTH) {
            throw InvalidAccount::because(\sprintf('an account identifier holds 1 to %d bytes; got %d', self::MAX_LENGTH, \strlen($id)));
        }

        if (1 === preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw InvalidAccount::because('an account identifier holds no control character');
        }

        return $id;
    }
}
