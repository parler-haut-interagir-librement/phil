<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Exception;

use DomainException;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\Ddd\Exception\DomainError;

/**
 * A template, a contract or a signature that cannot be as asked.
 */
final class ContractRefused extends DomainException implements DomainError
{
    public static function invalidTemplate(string $code, string $why): self
    {
        return new self(\sprintf('The contract template "%s" is invalid: %s.', $code, $why));
    }

    public static function unknownTemplate(string $code): self
    {
        return new self(\sprintf('No contract template is known as "%s".', $code));
    }

    /**
     * @param array<string> $fields
     */
    public static function missingFields(string $template, array $fields): self
    {
        return new self(\sprintf('The contract template "%s" needs the fields %s.', $template, implode(', ', $fields)));
    }

    public static function unknown(string $id): self
    {
        return new self(\sprintf('No contract is known as "%s".', $id));
    }

    public static function invalidParty(): self
    {
        return new self('A contract names its party by a stable identifier of 1 to 255 characters.');
    }

    public static function invalidSigner(string $why): self
    {
        return new self(\sprintf('A signer is invalid: %s.', $why));
    }

    /**
     * @param list<string> $roles
     */
    public static function signersMismatch(string $template, array $roles): self
    {
        return new self(\sprintf('The contract template "%s" is signed by exactly one signer for each of the roles %s.', $template, implode(', ', $roles)));
    }

    public static function status(string $id, ContractStatus $status, string $what): self
    {
        return new self(\sprintf('The contract %s is %s: it cannot %s.', $id, $status->value, $what));
    }

    public static function invalidToken(): self
    {
        return new self('The signing link is invalid, used or withdrawn.');
    }

    public static function documentChanged(string $id): self
    {
        return new self(\sprintf('The document signed is not the document of the contract %s.', $id));
    }

    public static function invalidSignature(): self
    {
        return new self('A signature is the full name of the signer, typed, of 1 to 255 characters.');
    }

    public static function invalidEvidence(): self
    {
        return new self('The address a signature came from is an IP address.');
    }

    public static function invalidReason(): self
    {
        return new self('A reason is 1 to 255 characters.');
    }

    public static function invalidRenewal(): self
    {
        return new self('A renewal lasts 1 to 120 months.');
    }

    public static function noTerm(string $id): self
    {
        return new self(\sprintf('The contract %s has no term: there is nothing to renew.', $id));
    }
}
