<?php

declare(strict_types=1);

namespace Phil\SpamProtection\Token;

use InvalidArgumentException;
use SensitiveParameter;
use SodiumException;

/**
 * Writes a token as `payload.signature` — both in URL-safe Base64, the signature an HMAC-SHA256 of the payload
 * under a key derived from the application's secret — and reads it back. A token read back is one this server issued:
 * a changed scope, date or nonce no longer matches its signature.
 *
 * The secrets are an ordered list: the first signs, and every one reads, so that the forms rendered before a rotation
 * still come back until the secret they were signed under is dropped.
 */
final readonly class TokenCodec
{
    /**
     * The label under which the key of the signatures is derived from the secret with HKDF-SHA256: a signature made
     * for another use of the same secret never matches.
     */
    public const string KEY_USAGE = 'phil_spam_protection.submission_token';

    public const int MIN_SECRET_LENGTH = 16;

    /** The active secret and up to seven it replaced: each one more costs every forged token one more HMAC. */
    public const int MAX_SECRETS = 8;

    private string $signingKey;

    /** @var array<string> the keys derived from every secret, the signing one included */
    private array $keys;

    /**
     * @param string $secret      the active secret, which signs the new tokens
     * @param string ...$previous the secrets it replaced, which still read the tokens signed under them
     *
     * @throws InvalidArgumentException when a secret is shorter than 16 bytes, a secret is given twice, or more than
     *                                  eight are given
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
        #[SensitiveParameter]
        string ...$previous,
    ) {
        $secrets = [$secret, ...$previous];

        if (\count($secrets) > self::MAX_SECRETS) {
            throw new InvalidArgumentException(\sprintf('At most %d secrets read the tokens: drop the oldest.', self::MAX_SECRETS));
        }

        foreach ($secrets as $one) {
            if (\strlen($one) < self::MIN_SECRET_LENGTH) {
                throw new InvalidArgumentException('The secret that signs the tokens is at least 16 bytes.');
            }
        }

        if (\count(array_unique($secrets)) < \count($secrets)) {
            throw new InvalidArgumentException('A secret of the tokens is given twice.');
        }

        $this->keys = array_map($this->derive(...), $secrets);
        $this->signingKey = $this->derive($secret);
    }

    public function encode(SubmissionToken $token): string
    {
        $payload = $token->payload();

        return $this->base64($payload).'.'.$this->base64($this->sign($payload, $this->signingKey));
    }

    /**
     * The token the string stands for, or `null` when it is malformed or its signature matches none of the secrets.
     */
    public function decode(string $encoded): ?SubmissionToken
    {
        $parts = explode('.', $encoded);

        if (2 !== \count($parts)) {
            return null;
        }

        $payload = $this->unbase64($parts[0]);
        $signature = $this->unbase64($parts[1]);

        if (null === $payload || null === $signature || !$this->signedUnderAnyKey($payload, $signature)) {
            return null;
        }

        $fields = explode('|', $payload);

        if (3 !== \count($fields) || 1 !== preg_match('/^\d+$/', $fields[1])) {
            return null;
        }

        try {
            return new SubmissionToken($fields[0], (int) $fields[1], $fields[2]);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Every key is tried, so the time taken says nothing of which secret signed the token.
     */
    private function signedUnderAnyKey(string $payload, string $signature): bool
    {
        $matched = false;

        foreach ($this->keys as $key) {
            $matched = hash_equals($this->sign($payload, $key), $signature) || $matched;
        }

        return $matched;
    }

    private function derive(#[SensitiveParameter] string $secret): string
    {
        return hash_hkdf('sha256', $secret, 32, self::KEY_USAGE);
    }

    private function sign(string $payload, #[SensitiveParameter] string $key): string
    {
        return hash_hmac('sha256', $payload, $key, true);
    }

    private function base64(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function unbase64(string $text): ?string
    {
        try {
            return sodium_base642bin($text, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            return null;
        }
    }
}
