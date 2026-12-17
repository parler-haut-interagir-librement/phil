<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Application;

use Phil\SecretsRotation\Advance;
use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\Step;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Advances secrets one by one, for the daily schedule and `phil:secrets-rotation:advance`: a secret that fails — a
 * ring another process moved past, a store that cannot write — is logged and the others still advance.
 *
 * The log names secrets, steps and versions, never a material; an exception is logged by its class and message,
 * which the library writes without key material, and never with its trace, whose arguments could hold one.
 */
final readonly class SecretsAdvancer
{
    public function __construct(
        private Rotator $rotator,
        private Inventory $inventory,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Handles `AdvanceSecrets`, named by the `handles` of its tag: the message carries nothing.
     */
    public function __invoke(): void
    {
        $this->advance();
    }

    /**
     * @param list<string> $secrets the secrets to advance; none advances the whole inventory, in its order
     *
     * @return array<string, Advance|SecretsRotationExceptionInterface> by secret, what advance() did or why it failed
     */
    public function advance(array $secrets = []): array
    {
        $outcomes = [];

        foreach ([] === $secrets ? $this->inventory->names() : $secrets as $secret) {
            try {
                $outcomes[$secret] = $advance = $this->rotator->advance($secret);
            } catch (SecretsRotationExceptionInterface $exception) {
                $outcomes[$secret] = $exception;
                $this->logger->error('Secret "{secret}" could not advance: {exception_class}: {reason}', [
                    'secret' => $secret,
                    'exception_class' => $exception::class,
                    'reason' => $exception->getMessage(),
                ]);

                continue;
            }

            $this->log($advance);
        }

        return $outcomes;
    }

    private function log(Advance $advance): void
    {
        $context = [
            'secret' => $advance->secret,
            'steps' => implode(', ', array_map(static fn (Step $step): string => $step->value, $advance->steps)),
            'version' => $advance->ring->current()->version,
            'reason' => $advance->reason,
        ];

        if ($advance->took(Step::Refused)) {
            $this->logger->warning('Secret "{secret}" was refused: {reason}', $context);
        } elseif ([] !== $advance->steps) {
            $this->logger->info('Secret "{secret}" advanced: {steps}; version {version} signs', $context);
        }
    }
}
