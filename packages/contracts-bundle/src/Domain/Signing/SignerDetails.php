<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Signing;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;

/**
 * Who signs for a role: their name and address, and the application's identifier of them when they have an account.
 */
final readonly class SignerDetails
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $reference = null,
    ) {
        if ('' === trim($name) || mb_strlen($name) > 255) {
            throw ContractRefused::invalidSigner('a name is 1 to 255 characters');
        }

        // PHP's check refuses an address longer than the 254 characters of RFC 5321, shorter than its column.
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw ContractRefused::invalidSigner(\sprintf('"%s" is not an email address', $email));
        }

        if (null !== $reference && ('' === $reference || \strlen($reference) > 255)) {
            throw ContractRefused::invalidSigner('a reference is 1 to 255 characters');
        }
    }
}
