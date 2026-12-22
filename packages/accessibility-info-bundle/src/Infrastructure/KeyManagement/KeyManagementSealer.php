<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\KeyManagement;

use Override;
use Phil\AccessibilityInfoBundle\Application\Contract\AccessNeedsSealer;
use Phil\AccessibilityInfoBundle\Domain\Exception\UnreadableAccessNeeds;
use SensitiveParameter;
use SodiumException;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeEncrypter;
use Symfony\Component\KeyManagement\Exception\ExceptionInterface;

/**
 * Envelope encryption by Symfony KeyManagement: a data key per value, wrapped by the master key the KMS keeps, the
 * context bound as associated data.
 */
final readonly class KeyManagementSealer implements AccessNeedsSealer
{
    private EnvelopeEncrypter $encrypter;

    public function __construct(
        DataKeyGeneratorInterface $kms,
        private string $keyId,
    ) {
        $this->encrypter = new EnvelopeEncrypter($kms);
    }

    #[Override]
    public function seal(#[SensitiveParameter] string $plaintext, string $context): string
    {
        return sodium_bin2base64((string) $this->encrypter->encrypt($this->keyId, $plaintext, $context), \SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    #[Override]
    public function open(string $sealed, string $context): string
    {
        try {
            return $this->encrypter->decrypt(Envelope::fromBytes(sodium_base642bin($sealed, \SODIUM_BASE64_VARIANT_ORIGINAL)), $context);
        } catch (ExceptionInterface|SodiumException $exception) {
            throw UnreadableAccessNeeds::because('Sealed access needs do not open: they were altered, moved to another row, or sealed under a master key the KMS does not hold.', $exception);
        }
    }
}
