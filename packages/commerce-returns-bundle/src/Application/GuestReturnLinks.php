<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * The signed tokens of the links of a return asked without an account: `<number>.<expiry>.<signature>`, the order
 * number in unpadded base64url, the expiry a Unix time, the signature an HMAC-SHA256 of the two, in unpadded
 * base64url, under a key derived from the secret with HKDF and the label `phil_commerce_returns.guest_link`, so that no
 * other use of the secret yields the same signatures.
 *
 * A token is read strictly: any other shape, a signature that does not match, compared in constant time, or an expiry
 * passed reads as no token at all.
 */
final readonly class GuestReturnLinks
{
    /** The HKDF label of the key of the signatures. */
    public const string KEY_LABEL = 'phil_commerce_returns.guest_link';

    private const string TOKEN = '/^([A-Za-z0-9_-]{2,86})\.([1-9][0-9]{0,11})\.([A-Za-z0-9_-]{43})$/D';

    private string $key;

    public function __construct(
        #[SensitiveParameter]
        string $secret,
    ) {
        if (\strlen($secret) < 32) {
            throw new InvalidArgumentException('The secret of the guest return links is 32 bytes or more.');
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::KEY_LABEL);
    }

    public function sign(string $orderNumber, DateTimeImmutable $expiresAt): string
    {
        $number = $this->encode($orderNumber);
        $expiry = (string) $expiresAt->getTimestamp();

        return $number.'.'.$expiry.'.'.$this->signature($number, $expiry);
    }

    /**
     * The number of the order the token names, or `null` when the token is wrong or expired at `$at`.
     */
    public function verify(#[SensitiveParameter] string $token, DateTimeImmutable $at): ?string
    {
        if (1 !== preg_match(self::TOKEN, $token, $parts)) {
            return null;
        }

        [, $number, $expiry, $signature] = $parts;

        if (!hash_equals($this->signature($number, $expiry), $signature) || (int) $expiry <= $at->getTimestamp()) {
            return null;
        }

        // A signed number was encoded by `sign()`: it decodes.
        return sodium_base642bin($number, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function signature(string $number, string $expiry): string
    {
        return $this->encode(hash_hmac('sha256', $number.'.'.$expiry, $this->key, true));
    }

    private function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
