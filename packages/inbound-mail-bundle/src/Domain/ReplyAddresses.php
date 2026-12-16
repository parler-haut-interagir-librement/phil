<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

use Phil\InboundMailBundle\Domain\Exception\InvalidReplyAddress;
use Phil\InboundMailBundle\Domain\Routing\Route;
use SensitiveParameter;

/**
 * Reply addresses that carry a thread: `local+r-<thread>-<signature>@domain`, the signature an HMAC-SHA256 of the base
 * address and the thread, cut to 64 bits, so that a reply finds its thread even when the mail program dropped
 * `In-Reply-To`, and nobody can write an address for a thread they were not sent.
 *
 * Everything is lowercase, since servers on the way may lower the local part: a thread is 1 to 36 lowercase letters,
 * digits and hyphens, which a UUID fits. The local part stays within the 64 characters SMTP allows.
 */
final readonly class ReplyAddresses
{
    public const int MIN_SECRET_BYTES = 32;

    public const int MAX_THREAD_LENGTH = 36;

    public const string KEY_LABEL = 'phil_inbound_mail.reply_address';

    private const string PREFIX = 'r-';

    private const int SIGNATURE_LENGTH = 16;

    /**
     * The key of the signatures, derived from the secret for this use alone.
     */
    private string $key;

    /**
     * @throws InvalidReplyAddress when the secret is shorter than 32 bytes
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
    ) {
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw InvalidReplyAddress::because(\sprintf('The secret of reply addresses is at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::KEY_LABEL);
    }

    /**
     * The reply address of a thread, on a base address that a route takes.
     *
     * @throws InvalidReplyAddress when the base address or the thread breaks its rules, or the local part grows past 64
     */
    public function for(string $address, string $thread): string
    {
        $base = Address::normalize($address);

        if (null === $base || str_contains(Address::local($base), Route::SEPARATOR)) {
            throw InvalidReplyAddress::because('A reply address is built on an address without sub-address.');
        }

        if (1 !== preg_match('/^[a-z0-9][a-z0-9-]{0,35}$/D', $thread)) {
            throw InvalidReplyAddress::because(\sprintf('A thread is 1 to %d lowercase letters, digits and hyphens.', self::MAX_THREAD_LENGTH));
        }

        $local = Address::local($base).Route::SEPARATOR.self::PREFIX.$thread.'-'.$this->signature($base, $thread);

        if (\strlen($local) > Address::MAX_LOCAL_LENGTH) {
            throw InvalidReplyAddress::because(\sprintf('The local part of the reply address is longer than %d characters: shorten the base address or the thread.', Address::MAX_LOCAL_LENGTH));
        }

        return $local.'@'.Address::domain($base);
    }

    /**
     * Whether a sub-address has the shape of a reply token, signed well or not.
     */
    public function isToken(?string $subaddress): bool
    {
        return null !== $subaddress && str_starts_with($subaddress, self::PREFIX);
    }

    /**
     * The thread a recipient carries, or null when it carries none or its signature is wrong.
     */
    public function thread(string $recipient): ?string
    {
        $recipient = Address::normalize($recipient);

        if (null === $recipient) {
            return null;
        }

        $parts = explode(Route::SEPARATOR, Address::local($recipient), 2);

        if (1 !== preg_match('/^r-([a-z0-9][a-z0-9-]{0,35})-([0-9a-f]{16})\z/', $parts[1] ?? '', $match)) {
            return null;
        }

        $base = $parts[0].'@'.Address::domain($recipient);

        return hash_equals($this->signature($base, $match[1]), $match[2]) ? $match[1] : null;
    }

    private function signature(string $base, string $thread): string
    {
        return substr(hash_hmac('sha256', $base."\0".$thread, $this->key), 0, self::SIGNATURE_LENGTH);
    }
}
