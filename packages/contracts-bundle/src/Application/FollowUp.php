<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Application;

use DateTimeImmutable;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Event\ContractEnding;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The daily round of the contracts: signers reminded every few days until the deadline, expiries recorded once the
 * deadline passed, and contracts in force told once per end that they end soon. Each step handles a batch at most; the
 * next run takes the rest.
 */
final readonly class FollowUp
{
    public function __construct(
        private ContractRepository $contracts,
        private Contracts $actions,
        private EventDispatcherInterface $dispatcher,
        private int $reminderDays,
        private int $endingDays,
        private int $batch,
    ) {
    }

    /**
     * @return int how many signers were sent a new link
     */
    public function remindSigners(DateTimeImmutable $at): int
    {
        $reminded = 0;

        foreach ($this->contracts->signersToRemind($at->modify(\sprintf('-%d days', $this->reminderDays)), $at, $this->batch) as $signer) {
            $this->actions->remind($signer->contractId, $signer->position, $at);
            ++$reminded;
        }

        return $reminded;
    }

    /**
     * @return int how many expiries were recorded
     */
    public function expireOverdue(DateTimeImmutable $at): int
    {
        $expired = 0;

        foreach ($this->contracts->pastDeadline($at, $this->batch) as $contract) {
            $this->actions->expire($contract->id, $at);
            ++$expired;
        }

        return $expired;
    }

    /**
     * @return int how many endings were told
     */
    public function remindEndings(DateTimeImmutable $at): int
    {
        $told = 0;

        foreach ($this->contracts->endingBetween($at, $at->modify(\sprintf('+%d days', $this->endingDays)), $this->batch) as $contract) {
            $endsAt = $contract->endsAt();
            \assert(null !== $endsAt);
            $contract->markEndingReminded();
            $this->dispatcher->dispatch(new ContractEnding($contract->id, $contract->template, $contract->party, $endsAt, $at));
            ++$told;
        }

        return $told;
    }
}
