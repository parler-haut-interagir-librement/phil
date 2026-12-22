<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\CommerceReturnsBundle\Application\Contract\GuestContacts;
use SensitiveParameter;

/**
 * The signed tokens of the links of a return asked without an account: `<number>.<expiry>.<email>.<signature>`, the
 * order number in unpadded base64url, the expiry a Unix time, the email an HMAC-SHA256 of the digest of the address the
 * link was asked for, the signature an HMAC-SHA256 of the three, both in unpadded base64url. Their keys are derived
 * from the secret with HKDF, each under its own label, so that no other use of the secret yields the same values.
 *
 * The digest of the address is keyed because a link ends up in histories and logs, where a plain SHA-256 would let
 * anyone test guessed addresses against it.
 *
 * A token is read strictly: any other shape, a signature that does not match, compared in constant time, an expiry
 * passed or an address that is no longer the order's reads as no token at all.
 */
final readonly class GuestReturnLinks
{
    /** The HKDF label of the key of the signatures. */
    public const string KEY_LABEL = 'phil_commerce_returns.guest_link';

    /** The HKDF label of the key of the email digests. */
    public const string EMAIL_KEY_LABEL = 'phil_commerce_returns.guest_link.email';

    private const string TOKEN = '/^([A-Za-z0-9_-]{2,86})\.([1-9][0-9]{0,11})\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{43})$/D';

    private string $key;

    private string $emailKey;

    public function __construct(
        #[SensitiveParameter]
        string $secret,
    ) {
        if (\strlen($secret) < 32) {
            throw new InvalidArgumentException('The secret of the guest return links is 32 bytes or more.');
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::KEY_LABEL);
        $this->emailKey = hash_hkdf('sha256', $secret, 32, self::EMAIL_KEY_LABEL);
    }

    /**
     * The SHA-256 of an address as the links and the refusals compare it: trimmed, in lower case.
     */
    public static function digest(#[SensitiveParameter] string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)), true);
    }

    public function sign(string $orderNumber, #[SensitiveParameter] string $email, DateTimeImmutable $expiresAt): string
    {
        $signed = $this->encode($orderNumber).'.'.$expiresAt->getTimestamp().'.'.$this->keyedDigest($email);

        return $signed.'.'.$this->signature($signed);
    }

    /**
     * The number of the order the token names, or `null` when the token is wrong, expired at `$at`, or signed for an
     * address other than the one `$contacts` tells now. Only a token signed here has its order looked up.
     */
    public function verify(#[SensitiveParameter] string $token, GuestContacts $contacts, DateTimeImmutable $at): ?string
    {
        if (1 !== preg_match(self::TOKEN, $token, $parts)) {
            return null;
        }

        [, $number, $expiry, $emailDigest, $signature] = $parts;

        if (!hash_equals($this->signature($number.'.'.$expiry.'.'.$emailDigest), $signature) || (int) $expiry <= $at->getTimestamp()) {
            return null;
        }

        // A signed number was encoded by `sign()`: it decodes.
        $orderNumber = sodium_base642bin($number, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $email = $contacts->emailOf($orderNumber);

        return null !== $email && hash_equals($this->keyedDigest($email), $emailDigest) ? $orderNumber : null;
    }

    private function signature(string $signed): string
    {
        return $this->encode(hash_hmac('sha256', $signed, $this->key, true));
    }

    private function keyedDigest(#[SensitiveParameter] string $email): string
    {
        return $this->encode(hash_hmac('sha256', self::digest($email), $this->emailKey, true));
    }

    private function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
