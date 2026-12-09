<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\KeyManagement;

use Override;
use Phil\FormsBundle\Domain\Contract\FieldSealer;
use Phil\FormsBundle\Domain\Exception\UnreadableValue;
use RuntimeException;
use SensitiveParameter;
use SodiumException;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeEncrypter;
use Symfony\Component\KeyManagement\Exception\ExceptionInterface;
use Symfony\Component\KeyManagement\Exception\KeyNotFoundException;

/**
 * Seals sensitive values by the envelope encryption of Symfony's KeyManagement component: a fresh data key per value
 * wrapped by a master key of the KMS, the value encrypted locally with AES-256-GCM, the context authenticated with it.
 *
 * A sealed value reads `phs1.<key>.<envelope>`: the master key's name and the envelope in base64url without padding.
 * The envelope's first byte names its format, 3, and its second the algorithm, 1 for this envelope encryption; both
 * are authenticated with the value, ahead of the context, so that a later algorithm — a hybrid post-quantum one —
 * comes as a new byte that no reader mistakes for this one. Values of format 2, sealed before the algorithm byte,
 * still open. The name is checked against the one the envelope carries, and a value opens under the master key it
 * names, so values sealed before the current key changed still open while the KMS holds their key. The component is
 * experimental: this adapter is the only class of the bundle that calls it.
 */
final readonly class KeyManagementFieldSealer implements FieldSealer
{
    public const string PREFIX = 'phs1.';

    /** The format every value is sealed in: its byte, the algorithm's byte, then the component's envelope. */
    public const int FORMAT = 3;

    /** The format before the algorithm byte, read and never written: the context alone is authenticated. */
    public const int LEGACY_FORMAT = 2;

    /** The KeyManagement component's envelope encryption, AES-256-GCM under a data key the KMS wraps. */
    public const int ALGORITHM = 1;

    private EnvelopeEncrypter $encrypter;

    public function __construct(
        DataKeyGeneratorInterface $kms,
        private string $keyId,
    ) {
        $this->encrypter = new EnvelopeEncrypter($kms);
    }

    /**
     * @throws KeyNotFoundException when the KMS has no master key of the configured name
     * @throws ExceptionInterface   when the KMS is unreachable or refuses
     */
    #[Override]
    public function seal(#[SensitiveParameter] string $value, string $context): string
    {
        $header = \chr(self::FORMAT).\chr(self::ALGORITHM);
        $envelope = $this->encrypter->encrypt($this->keyId, $value, $header.$context);

        return self::PREFIX.$this->encode($this->keyId).'.'.$this->encode($header.$envelope);
    }

    #[Override]
    public function open(string $sealed, string $context): string
    {
        $parts = explode('.', $sealed);

        if (3 !== \count($parts) || self::PREFIX !== $parts[0].'.') {
            throw UnreadableValue::of($context);
        }

        $keyId = $this->decode($parts[1]);
        $bytes = $this->decode($parts[2]);

        if (null === $keyId || null === $bytes) {
            throw UnreadableValue::of($context);
        }

        // The header is fixed in length, so the authenticated data cannot be read as another header and context.
        $header = \chr(self::FORMAT).\chr(self::ALGORITHM);
        [$aad, $frame] = match (true) {
            str_starts_with($bytes, $header) => [$header.$context, substr($bytes, 2)],
            str_starts_with($bytes, \chr(self::LEGACY_FORMAT)) => [$context, substr($bytes, 1)],
            default => throw UnreadableValue::of($context),
        };

        try {
            $envelope = Envelope::fromBytes($frame);
        } catch (ExceptionInterface $exception) {
            throw UnreadableValue::of($context, $exception);
        }

        if ($envelope->keyId !== $keyId) {
            throw UnreadableValue::of($context);
        }

        try {
            return $this->encrypter->decrypt($envelope, $aad);
        } catch (ExceptionInterface|RuntimeException $exception) {
            throw UnreadableValue::of($context, $exception);
        }
    }

    private function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function decode(string $text): ?string
    {
        try {
            return sodium_base642bin($text, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            return null;
        }
    }
}
