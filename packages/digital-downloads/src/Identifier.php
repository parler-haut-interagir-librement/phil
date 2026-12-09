<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * The identifiers the application gives products, files, formats and orders: up to 128 letters, digits, `_`, `.`, `:`
 * or `-`, starting with a letter or a digit.
 */
final class Identifier
{
    private function __construct()
    {
    }

    public static function check(string $identifier, string $of): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $identifier)) {
            throw InvalidDownload::because(\sprintf('"%s" is not the identifier of %s: up to 128 letters, digits, "_", ".", ":" or "-".', mb_scrub(substr($identifier, 0, 160)), $of));
        }

        return $identifier;
    }
}
