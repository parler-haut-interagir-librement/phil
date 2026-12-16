<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\KeyManagement;

use Override;
use Phil\FormsAutosaveBundle\Application\Contract\DraftSealer;
use RuntimeException;
use SensitiveParameter;
use SodiumException;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeEncrypter;
use Symfony\Component\KeyManagement\Exception\ExceptionInterface;
use Symfony\Component\KeyManagement\Exception\KeyNotFoundException;

/**
 * Seals drafts by the envelope encryption of Symfony's KeyManagement component: a fresh data key per draft wrapped by
 * a master key of the KMS, the content encrypted locally with AES-256-GCM, the context authenticated with it. The
 * sealed text is, in standard base64, a byte of format, 3, a byte of algorithm, 1 for this envelope encryption, then
 * the envelope; both bytes are authenticated ahead of the context, so that a later algorithm — a hybrid post-quantum
 * one — comes as a new byte that no reader mistakes for this one. A draft sealed before the format byte, the envelope
 * alone, still opens. The envelope carries the master key's name, so a draft sealed before the configured key changed
 * still opens while the KMS holds its key.
 *
 * The component is experimental: this adapter is the only class of the bundle that calls it.
 */
final readonly class KeyManagementSealer implements DraftSealer
{
    /** The format every draft is sealed in: its byte, the algorithm's byte, then the component's envelope. */
    public const int FORMAT = 3;

    /** The KeyManagement component's envelope encryption, AES-256-GCM under a data key the KMS wraps. */
    public const int ALGORITHM = 1;

    /** The first byte of the component's self-contained envelope: a draft sealed before the format byte. */
    private const string LEGACY_FRAME = "\1";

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
    public function seal(#[SensitiveParameter] string $content, string $context): string
    {
        $header = $this->header();

        return sodium_bin2base64($header.$this->encrypter->encrypt($this->keyId, $content, $header.$context), \SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    #[Override]
    public function open(string $sealed, string $context): ?string
    {
        try {
            $bytes = sodium_base642bin($sealed, \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (SodiumException) {
            return null;
        }

        // The header is fixed in length, so the authenticated data cannot be read as another header and context.
        $header = $this->header();

        return match (true) {
            str_starts_with($bytes, $header) => $this->decrypt(substr($bytes, 2), $header.$context),
            str_starts_with($bytes, self::LEGACY_FRAME) => $this->decrypt($bytes, $context),
            default => null,
        };
    }

    private function decrypt(string $frame, string $aad): ?string
    {
        try {
            return $this->encrypter->decrypt(Envelope::fromBytes($frame), $aad);
        } catch (ExceptionInterface|RuntimeException) {
            return null;
        }
    }

    private function header(): string
    {
        return \chr(self::FORMAT).\chr(self::ALGORITHM);
    }
}
