<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Application;

use Phil\UserSecretsBundle\Application\Encryption\Envelope;
use Phil\UserSecretsBundle\Application\Exception\UnreadableSecret;
use Phil\UserSecretsBundle\Domain\Contract\StoredSecretRepository;
use Phil\UserSecretsBundle\Domain\Encryption\SealedFormat;
use Phil\UserSecretsBundle\Domain\Exception\InvalidSecret;

/**
 * Opens every secret that is not revoked, batch by batch, and names those that do not open. Nothing is written, no
 * value leaves this class, and the owners' last use does not move.
 */
final readonly class SecretVerification
{
    public function __construct(
        private StoredSecretRepository $secrets,
        private Envelope $envelope,
    ) {
    }

    /**
     * @throws InvalidSecret when the batch size is below 1
     */
    public function verify(int $batchSize): VerificationReport
    {
        if ($batchSize < 1) {
            throw InvalidSecret::because('A verification batch holds at least one secret.');
        }

        $readable = 0;
        $unreadable = [];
        $after = null;

        do {
            // No key has the empty identifier: every secret is sealed under another one.
            $batch = $this->secrets->toReseal('', SealedFormat::current(), $batchSize, $after);

            foreach ($batch as $secret) {
                try {
                    $this->envelope->open($secret);
                    ++$readable;
                } catch (UnreadableSecret) {
                    $unreadable[] = ['owner' => $secret->owner(), 'name' => $secret->name(), 'keyId' => $secret->sealed()->keyId];
                }
            }

            $after = array_last($batch);
        } while ([] !== $batch);

        return new VerificationReport($readable, $unreadable);
    }
}
