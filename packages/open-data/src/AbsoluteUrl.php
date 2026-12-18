<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Exception\InvalidOpenData;

/**
 * Checks the addresses the descriptions point to: harvesters follow them, so each is an absolute http or https URL.
 */
final class AbsoluteUrl
{
    /**
     * @throws InvalidOpenData when the address is not an absolute http or https URL without spaces or control characters
     */
    public static function checked(string $url): string
    {
        if (1 !== preg_match('~\Ahttps?://[^\s/?#@]+(?:[/?#]\S*)?\z~i', $url) || 1 === preg_match('/[\x00-\x1F\x7F]/', $url)) {
            throw InvalidOpenData::because(\sprintf('"%s" is not an absolute http or https URL', $url));
        }

        return $url;
    }
}
