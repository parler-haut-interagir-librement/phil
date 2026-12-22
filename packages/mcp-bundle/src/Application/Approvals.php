<?php

declare(strict_types=1);

namespace Phil\McpBundle\Application;

use DateInterval;
use Phil\McpBundle\Application\Contract\ApprovalLock;
use Phil\McpBundle\Application\Contract\ApprovalStore;
use Phil\McpBundle\Application\Contract\CallJournal;
use Phil\McpBundle\Application\Exception\UnknownApproval;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Domain\Approval\ArgumentsFingerprint;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Domain\Refusal;
use Phil\McpBundle\Domain\ToolDefinition;
use Psr\Clock\ClockInterface;

/**
 * The human approval of every call that writes: the agent's call asks for it and is refused, a person — the operator
 * in the console, or the owner of the token on the page of the approvals — approves or denies it, and the same call made
 * again runs once. Every read and change of the approvals holds the lock, so that two identical calls made at the same
 * instant use one approval once between them.
 */
final readonly class Approvals
{
    /**
     * @param int<1, max> $ttl how many seconds an approval waits for its decision, then for its call
     */
    public function __construct(
        private ApprovalStore $store,
        private ApprovalLock $lock,
        private ClockInterface $clock,
        private int $ttl = 900,
        private ?CallJournal $journal = null,
    ) {
    }

    /**
     * @return list<Approval> the approvals waiting for a person, the oldest first
     */
    public function pending(): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(
            $this->store->all(),
            static fn (Approval $approval): bool => ApprovalStatus::Pending === $approval->status() && !$approval->hasExpiredAt($now),
        ));
    }

    /**
     * @return list<Approval> the approvals waiting for this owner of tokens, the oldest first
     */
    public function pendingFor(string $owner): array
    {
        return array_values(array_filter($this->pending(), static fn (Approval $approval): bool => $approval->isOwnedBy($owner)));
    }

    /**
     * @param string|null $owner the owner of the token deciding on the page; null for the operator, who decides on any
     *
     * @throws UnknownApproval when no approval of this id waits, or none for this owner
     */
    public function approve(string $id, ?string $owner = null): Approval
    {
        return $this->decide($id, true, $owner);
    }

    /**
     * @param string|null $owner the owner of the token deciding on the page; null for the operator, who decides on any
     *
     * @throws UnknownApproval when no approval of this id waits, or none for this owner
     */
    public function deny(string $id, ?string $owner = null): Approval
    {
        return $this->decide($id, false, $owner);
    }

    /**
     * Lets a call that writes run, once, if a person approved it.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @throws ToolCallRefused while the approval waits, or when it was denied
     */
    public function settle(ToolDefinition $tool, array $arguments, Caller $caller): void
    {
        $this->lock->hold(fn () => $this->settleHeld($tool, $arguments, $caller));
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    private function settleHeld(ToolDefinition $tool, array $arguments, Caller $caller): void
    {
        $now = $this->clock->now();
        $fingerprint = ArgumentsFingerprint::of($arguments);

        foreach ($this->store->all() as $approval) {
            if (!$approval->isOpenAt($now) || !$approval->isFor($tool->name, $fingerprint, $caller->id)) {
                continue;
            }

            if ($approval->use($now)) {
                $this->store->save($approval);

                return;
            }

            throw new ToolCallRefused(ApprovalStatus::Denied === $approval->status() ? Refusal::ApprovalDenied : Refusal::ApprovalRequired, $tool->name, $approval->id);
        }

        $approval = new Approval(sodium_bin2hex(random_bytes(10)), $tool->name, $arguments, $caller->id, $now, $now->add(new DateInterval(\sprintf('PT%dS', $this->ttl))), owner: $caller->owner);
        $this->store->save($approval);

        throw new ToolCallRefused(Refusal::ApprovalRequired, $tool->name, $approval->id);
    }

    private function decide(string $id, bool $approve, ?string $owner): Approval
    {
        $approval = $this->lock->hold(function () use ($id, $approve, $owner): Approval {
            $now = $this->clock->now();
            $approval = $this->store->find($id);

            // Another owner's approval reads as unknown: the page tells nobody which ids exist.
            if (!$approval instanceof Approval || (null !== $owner && !$approval->isOwnedBy($owner)) || !($approve ? $approval->approve($now) : $approval->deny($now))) {
                throw UnknownApproval::withId($id);
            }

            $this->store->save($approval);

            return $approval;
        });

        $this->journal?->decided($approval, $owner);

        return $approval;
    }
}
