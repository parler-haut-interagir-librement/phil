<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Exception\InvalidConfiguration;
use SensitiveParameter;

/**
 * Turns a fact into a keyed digest, so that a velocity signal counts submissions without keeping an email address, a
 * postal address or an IP address. The digest is an HMAC-SHA256 under a key derived from the application's secret by
 * HKDF, under a label of its own, and separated by the kind of fact: the same text never gives the same digest as an
 * email and as an address, a digest made here never matches one made with the same secret for another use, and nobody
 * without the secret can test a guess against a stored digest.
 */
final readonly class Digester
{
    public const int MIN_SECRET_BYTES = 32;

    /** The label of the key derived from the secret. */
    public const string KEY_LABEL = 'phil_fraud_signals.velocity';

    private string $key;

    public function __construct(#[SensitiveParameter] string $secret)
    {
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw new InvalidConfiguration(\sprintf('The secret of the digests holds at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::KEY_LABEL);
    }

    /**
     * The digest of the fact of that submission, in lowercase hexadecimal, or null when the submission does not hold it.
     */
    public function digest(VelocityKey $key, Submission $submission): ?string
    {
        $normalized = match ($key) {
            VelocityKey::Email => null === $submission->email ? null : $this->email($submission->email),
            VelocityKey::ShippingAddress => null === $submission->shippingAddress ? null : $this->address($submission->shippingAddress),
            VelocityKey::IpNetwork => null === $submission->ip ? null : IpAddress::network($submission->ip),
            VelocityKey::PaymentFingerprint => $submission->paymentFingerprint,
        };

        if (null === $normalized) {
            return null;
        }

        return hash_hmac('sha256', $key->value."\0".$normalized, $this->key);
    }

    /**
     * The address in lowercase, without the `+tag` of its local part: `Ana+shop@Example.org` counts as `ana@example.org`.
     */
    private function email(string $email): string
    {
        $parts = explode('@', mb_strtolower($email));
        $domain = array_pop($parts);
        $local = implode('@', $parts);
        $plus = strpos($local, '+');

        if (false !== $plus && $plus > 0) {
            $local = substr($local, 0, $plus);
        }

        return $local.'@'.$domain;
    }

    /**
     * The address in lowercase, every run of spaces and punctuation folded into one space: `12, Rue  Ste-Anne` and
     * `12 rue ste anne` count as one.
     */
    private function address(string $address): string
    {
        return trim((string) preg_replace('/[\s\p{P}]+/u', ' ', mb_strtolower($address)));
    }
}
