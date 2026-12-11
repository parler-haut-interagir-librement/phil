<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;
use LogicException;
use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\Exception\InvalidKeys;
use SensitiveParameter;
use SodiumException;

/**
 * The tokens of the one-click keep-alive link: an HMAC-SHA-256 under a context, bound to the account and to the second
 * its warning went out, in canonical base64url.
 *
 * Keys rotate: the first signs, every one verifies, all of them computed and compared in constant time. A token holds
 * 395 characters at most. It stays valid as long as the warning it names: the runner keeps an account once, and a link
 * followed twice finds no warning the second time. The keys are kept out of var_dump() and print_r(), and the object
 * refuses PHP serialization.
 */
final readonly class KeepAliveTokens
{
    public const int MAX_KEYS = 32;

    public const int MIN_KEY_LENGTH = 32;

    public const int MAX_LENGTH = 395;

    private const string VERSION = "\x01";

    private const int MAC_LENGTH = 32;

    // The version byte and the second of the warning, before the account identifier.
    private const int HEADER_LENGTH = 9;

    /** @var non-empty-list<string> */
    private array $keys;

    /**
     * @param list<string> $keys the signing key first, then the keys that still verify; 32 bytes or more each
     */
    public function __construct(
        #[SensitiveParameter]
        array $keys,
        private string $context = 'phil/account-lifecycle keep-alive',
    ) {
        if ([] === $keys || \count($keys) > self::MAX_KEYS) {
            throw InvalidKeys::because(\sprintf('1 to %d keys sign and verify; got %d', self::MAX_KEYS, \count($keys)));
        }

        foreach ($keys as $index => $key) {
            if (\strlen($key) < self::MIN_KEY_LENGTH) {
                throw InvalidKeys::because(\sprintf('key %d holds %d bytes; a key holds %d or more', $index, \strlen($key), self::MIN_KEY_LENGTH));
            }
        }

        if ('' === $context) {
            throw InvalidKeys::because('the context of the tokens is not empty');
        }

        $this->keys = $keys;
    }

    public function issue(string $accountId, DateTimeImmutable $warnedAt): string
    {
        $payload = self::VERSION.pack('J', $warnedAt->getTimestamp()).AccountId::check($accountId);

        return sodium_bin2base64($payload.$this->mac($this->keys[0], $payload), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * What a token says, or null for any token that is not one of ours: too long, not canonical base64url, signed under
     * no key, or naming no valid account.
     */
    public function verify(string $token): ?KeepAliveClaim
    {
        // libsodium refuses padding, foreign characters and stray trailing bits: only the canonical text decodes. A text
        // over the bound is not decoded at all — it would name an identifier over 255 bytes — and matches no key.
        try {
            $raw = \strlen($token) <= self::MAX_LENGTH ? sodium_base642bin($token, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING) : '';
        } catch (SodiumException) {
            return null;
        }

        // A text shorter than a MAC leaves an empty payload and a short MAC, which no key matches.
        $payload = substr($raw, 0, -self::MAC_LENGTH);
        $mac = substr($raw, -self::MAC_LENGTH);
        $valid = false;

        // Every key is computed and compared, without stopping at the first match.
        foreach ($this->keys as $key) {
            $valid = hash_equals($this->mac($key, $payload), $mac) || $valid;
        }

        if (!$valid || self::VERSION !== $payload[0]) {
            return null;
        }

        /** @var array{1: int} $seconds */
        $seconds = unpack('J', $payload, 1);

        try {
            $accountId = AccountId::check(substr($payload, self::HEADER_LENGTH));
        } catch (InvalidAccount) {
            return null;
        }

        return new KeepAliveClaim($accountId, new DateTimeImmutable('@'.$seconds[1]));
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['keys' => \count($this->keys).' hidden', 'context' => $this->context];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('Keep-alive keys are not serialized.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): never
    {
        throw new LogicException('Keep-alive keys are not unserialized.');
    }

    private function mac(string $key, string $payload): string
    {
        return hash_hmac('sha256', pack('N', \strlen($this->context)).$this->context.$payload, $key, true);
    }
}
