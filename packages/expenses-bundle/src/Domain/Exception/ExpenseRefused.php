<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Policy\PolicyViolation;

/**
 * A policy, a claim or a step of its review that cannot be as asked.
 */
final class ExpenseRefused extends DomainException implements DomainError
{
    /** @var list<PolicyViolation> */
    private array $violations = [];

    public static function invalidPolicy(string $why): self
    {
        return new self(\sprintf('The expense policy is invalid: %s.', $why));
    }

    public static function unknownCategory(string $code): self
    {
        return new self(\sprintf('No expense category is known as "%s".', $code));
    }

    public static function unknown(string $id): self
    {
        return new self(\sprintf('No expense claim is known as "%s".', $id));
    }

    public static function invalid(string $what, string $rule): self
    {
        return new self(\sprintf('The %s is invalid: %s.', $what, $rule));
    }

    public static function status(string $id, ClaimStatus $status, string $action): self
    {
        return new self(\sprintf('The expense claim %s is %s and cannot %s.', $id, $status->value, $action));
    }

    public static function notTheRequester(string $id): self
    {
        return new self(\sprintf('Only the requester of the expense claim %s may change it.', $id));
    }

    /**
     * Nobody approves, rejects, returns or pays an expense they claimed, nor gives both approvals of one claim.
     */
    public static function conflictOfInterest(string $id, string $why): self
    {
        return new self(\sprintf('The expense claim %s needs someone else: %s.', $id, $why));
    }

    public static function noMileage(): self
    {
        return new self('An invoice holds no mileage: mileage is reimbursed to the person who drove.');
    }

    public static function unknownLine(string $id, int $position): self
    {
        return new self(\sprintf('The expense claim %s has no line %d.', $id, $position));
    }

    public static function unknownReceipt(string $id, string $receipt): self
    {
        return new self(\sprintf('The expense claim %s has no receipt %s.', $id, $receipt));
    }

    /**
     * @param non-empty-list<PolicyViolation> $violations
     */
    public static function policyBroken(string $id, array $violations): self
    {
        $refused = new self(\sprintf('The expense claim %s breaks the policy: %s.', $id, implode('; ', array_map(static fn (PolicyViolation $violation): string => $violation->describe(), $violations))));
        $refused->violations = $violations;

        return $refused;
    }

    /**
     * @return list<PolicyViolation> what the claim breaks, when the policy refused it; none otherwise
     */
    public function violations(): array
    {
        return $this->violations;
    }
}
