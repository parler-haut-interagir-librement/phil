<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use Phil\ShareLinks\ShareLink;
use SensitiveParameter;
use SodiumException;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Keeps the password a visitor typed for a link, sealed with XSalsa20-Poly1305 under a key derived for this use alone,
 * in a cookie scoped to the path of the link and ending with the browser session. Each page reads it back and hands it
 * to `ShareLinks::open()`, which checks it again: a revoked or expired link stays closed, and nothing else is trusted
 * from the cookie.
 */
final readonly class PasswordCookie
{
    public const string NAME = 'phil_share_link';

    private const string KEY_LABEL = 'phil_share_links.password_cookie';

    private string $key;

    public function __construct(#[SensitiveParameter] string $secret)
    {
        $this->key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::KEY_LABEL);
    }

    /**
     * @param string $path the path of the link, which covers the pages of its descendants
     */
    public function seal(ShareLink $link, #[SensitiveParameter] string $password, string $path, bool $secure): Cookie
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = sodium_crypto_secretbox($link->id."\0".$password, $nonce, $this->key);

        // Cookie::create() ends the cookie with the session, HttpOnly and SameSite=Lax by default.
        return Cookie::create(self::NAME, sodium_bin2base64($nonce.$sealed, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), path: $path, secure: $secure);
    }

    /**
     * The password sealed for this link, or null when the cookie is missing, altered or sealed for another link.
     */
    public function open(Request $request, ShareLink $link): ?string
    {
        try {
            $bytes = sodium_base642bin($request->cookies->getString(self::NAME), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            return null;
        }

        if (\strlen($bytes) < \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }

        $opened = sodium_crypto_secretbox_open(
            substr($bytes, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($bytes, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );

        if (false === $opened || !str_starts_with($opened, $link->id."\0")) {
            return null;
        }

        return substr($opened, \strlen($link->id) + 1);
    }
}
