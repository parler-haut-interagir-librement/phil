<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\KeyManagement;

use Override;
use Phil\InboundMailBundle\Application\Contract\RawMessageSealerInterface;
use SensitiveParameter;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeEncrypter;
use Symfony\Component\KeyManagement\Exception\ExceptionInterface;
use Symfony\Component\KeyManagement\Exception\KeyNotFoundException;

/**
 * Seals raw messages by the envelope encryption of Symfony's KeyManagement component: a fresh data key per message
 * wrapped by a master key of the KMS, the message encrypted locally with AES-256-GCM, its key authenticated with it.
 * The sealed bytes carry the master key's name, so a message sealed before the configured key changed still opens
 * while the KMS holds its key.
 *
 * The component is experimental: this adapter is the only class of the bundle that calls it.
 */
final readonly class KeyManagementSealer implements RawMessageSealerInterface
{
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
        return (string) $this->encrypter->encrypt($this->keyId, $content, $context);
    }

    #[Override]
    public function open(string $sealed, string $context): ?string
    {
        try {
            return $this->encrypter->decrypt(Envelope::fromBytes($sealed), $context);
        } catch (ExceptionInterface) {
            return null;
        }
    }
}
