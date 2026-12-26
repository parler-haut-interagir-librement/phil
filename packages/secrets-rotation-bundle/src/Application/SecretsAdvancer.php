<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Application;

use Phil\SecretsRotation\Advance;
use Phil\SecretsRotation\Exception\ForeignFailure;
use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\Step;
use Phil\SecretsRotationBundle\Application\Exception\EmptyStore;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Advances secrets one by one, for the daily schedule and `phil:secrets-rotation:advance`: a secret that fails — a
 * ring another process moved past, a store that cannot write, a tester that throws — is logged and the others still
 * advance.
 *
 * The log names secrets, steps and versions, never a material; an exception is logged by its class and message,
 * which the library writes without key material, and never with its trace, whose arguments could hold one. An exception
 * from outside the library is a `ForeignFailure`, which leaves its message out.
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
        try {
            $this->advance();
        } catch (EmptyStore) {
            // Logged by advance(): a retry of the message would find the same store.
        }
    }

    /**
     * @param list<string> $secrets           the secrets to advance; none advances the whole inventory, in its order
     * @param bool         $firstInstallation whether the store may hold no ring at all yet
     *
     * @return array<string, Advance|SecretsRotationExceptionInterface> by secret, what advance() did or why it failed
     *
     * @throws EmptyStore when no secret of the inventory has a ring and this is not a first installation
     */
    public function advance(array $secrets = [], bool $firstInstallation = false): array
    {
        $secrets = [] === $secrets ? $this->inventory->names() : $secrets;

        if (!$firstInstallation && [] !== $secrets && !$this->rotator->hasRings()) {
            $emptyStore = EmptyStore::beforeInstallation();
            $this->logger->error($emptyStore->getMessage());

            throw $emptyStore;
        }

        $outcomes = [];

        foreach ($secrets as $secret) {
            try {
                $outcomes[$secret] = $advance = $this->rotator->advance($secret);
            } catch (Throwable $throwable) {
                $outcomes[$secret] = $exception = ForeignFailure::of($secret, $throwable);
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
