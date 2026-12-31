<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WalletPasses\Exception\PassRefused;

/**
 * The checks every text and address of a pass goes through.
 *
 * @internal
 */
final class Text
{
    public const int MAX_CHARACTERS = 4096;

    /**
     * A text on one line, without a control character.
     */
    public static function line(string $text, string $what): string
    {
        return self::checked($text, $what, '/[\x00-\x1F\x7F]/');
    }

    /**
     * A text of one or more lines, ended by line feeds.
     */
    public static function block(string $text, string $what): string
    {
        return self::checked(str_replace("\r\n", "\n", $text), $what, '/[\x00-\x08\x0B-\x1F\x7F]/');
    }

    /**
     * An address a wallet opens or fetches: public, and in HTTPS.
     */
    public static function https(string $address, string $what): string
    {
        try {
            $url = Url::fromString($address);
        } catch (UrlException) {
            throw PassRefused::because(\sprintf('%s is not a valid address.', $what));
        }

        if ('https' !== $url->scheme) {
            throw PassRefused::because(\sprintf('%s is an HTTPS address.', $what));
        }

        return $url->toString();
    }

    private static function checked(string $text, string $what, string $refused): string
    {
        if ('' === trim($text) || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > self::MAX_CHARACTERS) {
            throw PassRefused::because(\sprintf('%s is UTF-8 text of 1 to %d characters.', $what, self::MAX_CHARACTERS));
        }

        if (1 === preg_match($refused, $text)) {
            throw PassRefused::because(\sprintf('%s holds a control character.', $what));
        }

        return $text;
    }
}
