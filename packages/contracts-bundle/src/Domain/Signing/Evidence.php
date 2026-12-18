<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Signing;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;

/**
 * Where a signature or a refusal came from, kept in the journal and the certificate of completion: the IP address and
 * the browser, as the request gave them.
 */
final readonly class Evidence
{
    private const int USER_AGENT_BYTES = 512;

    private function __construct(
        public ?string $ip,
        public ?string $userAgent,
    ) {
    }

    public static function of(?string $ip, ?string $userAgent): self
    {
        if (null !== $ip && false === filter_var($ip, \FILTER_VALIDATE_IP)) {
            throw ContractRefused::invalidEvidence();
        }

        // Cut on a character boundary: a browser's name is no reason to refuse a signature.
        return new self($ip, null === $userAgent ? null : mb_strcut($userAgent, 0, self::USER_AGENT_BYTES, 'UTF-8'));
    }

    public static function none(): self
    {
        return new self(null, null);
    }
}
