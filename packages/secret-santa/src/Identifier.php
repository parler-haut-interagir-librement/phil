<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Phil\SecretSanta\Exception\InvalidInput;

/**
 * The participant identifiers the library accepts: the application's own keys, from 1 to 255 bytes of UTF-8, without
 * control characters. Names stay in the application, so two people with the same first name never collide.
 *
 * @internal
 */
final class Identifier
{
    public const int MAX_BYTES = 255;

    public static function check(string $id): string
    {
        if (\strlen($id) > self::MAX_BYTES || 1 !== preg_match('/\A[^\x00-\x1F\x7F]+\z/u', $id)) {
            throw InvalidInput::because('A participant identifier is 1 to 255 bytes of UTF-8 without control characters.');
        }

        return $id;
    }

    /**
     * @param array<array-key, mixed> $ids
     *
     * @return list<string> the identifiers, checked, each once, in byte order
     */
    public static function checkList(array $ids, int $min, int $max): array
    {
        if (\count($ids) < $min || \count($ids) > $max) {
            throw InvalidInput::because(\sprintf('Give from %d to %d participants.', $min, $max));
        }

        $seen = [];

        foreach ($ids as $id) {
            if (!\is_string($id)) {
                throw InvalidInput::because('A participant identifier is a string.');
            }

            if (isset($seen[self::check($id)])) {
                throw InvalidInput::because('A participant is listed twice.');
            }

            $seen[$id] = $id;
        }

        $list = array_values($seen);
        sort($list, \SORT_STRING);

        return $list;
    }
}
