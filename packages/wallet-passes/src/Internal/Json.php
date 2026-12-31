<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

/**
 * Reads one short code in the JSON a service answers.
 *
 * @internal
 */
final class Json
{
    /**
     * The code at a path, such as `error.status`; null when there is none, or it is not a plain word: the rest of an
     * answer may repeat what was sent, and must not reach a message or a log.
     *
     * @param non-empty-list<string> $path
     */
    public static function text(string $json, array $path): ?string
    {
        $value = json_decode($json, true, 16);

        foreach ($path as $key) {
            $value = \is_array($value) ? $value[$key] ?? null : null;
        }

        return \is_string($value) && 1 === preg_match('/^[A-Za-z_]{1,64}$/D', $value) ? $value : null;
    }
}
