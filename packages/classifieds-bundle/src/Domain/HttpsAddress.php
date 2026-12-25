<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * An address the configuration gives, for a link of a page.
 *
 * @internal
 */
final class HttpsAddress
{
    private function __construct()
    {
    }

    /**
     * @return string|null null when it is not an `https` address
     */
    public static function of(string $address): ?string
    {
        try {
            $address = Url::fromString($address)->toString();
        } catch (UrlException) {
            return null;
        }

        return str_starts_with($address, 'https://') ? $address : null;
    }
}
