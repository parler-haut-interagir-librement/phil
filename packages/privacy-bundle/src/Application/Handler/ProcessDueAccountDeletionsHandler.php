<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Handler;

use Phil\PrivacyBundle\Application\AccountDeletion\AccountDeletions;
use Phil\PrivacyBundle\Application\Exception\AccountDeletionSweepFailed;
use Phil\PrivacyBundle\Application\Message\AdvanceAccountDeletion;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Sends one message per request that is due, so that one slow erasure does not hold the others. Without a transport, the
 * bus runs each message here: one that fails does not hold the others either, and the sweep reports it once they are all
 * sent. A transport that is down stops the sweep. `ProcessDueAccountDeletions` carries nothing: the tag of the service names it.
 */
final readonly class ProcessDueAccountDeletionsHandler
{
    public const int BATCH = 100;

    public function __construct(
        private AccountDeletions $deletions,
        private MessageBusInterface $bus,
        private ?ResetInterface $resetter = null,
    ) {
    }

    /**
     * @throws AccountDeletionSweepFailed
     */
    public function __invoke(): void
    {
        $failures = [];
        $purge = null;

        // First, so that a transport that is down keeps no export past its time.
        try {
            $this->deletions->purgeExpiredExports();
        } catch (Throwable $throwable) {
            $purge = get_debug_type($throwable);
            $this->resetter?->reset();
        }

        foreach ($this->deletions->due(self::BATCH) as $id) {
            try {
                $this->bus->dispatch(new AdvanceAccountDeletion($id));
            } catch (TransportException $transportException) {
                throw $transportException;
            } catch (Throwable $throwable) {
                $failures[$id] = get_debug_type($throwable instanceof HandlerFailedException ? $throwable->getPrevious() : $throwable);
                $this->resetter?->reset();
            }
        }

        if ([] !== $failures || null !== $purge) {
            throw new AccountDeletionSweepFailed($failures, $purge);
        }
    }
}
