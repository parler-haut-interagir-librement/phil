<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Event;

use DateTimeImmutable;
use SensitiveParameter;

/**
 * A signer's turn came, or a reminder: the application's listener sends them the link, built from the token, before
 * the deadline.
 *
 * This event is the only place the token is ever readable: the bundle keeps its hash. A listener sends it, never
 * logs nor stores it.
 */
final readonly class SignatureRequested extends ContractEvent
{
    public function __construct(
        string $contractId,
        string $template,
        string $party,
        public int $signerPosition,
        public string $role,
        public string $name,
        public string $email,
        #[SensitiveParameter]
        public string $token,
        public DateTimeImmutable $deadline,
        public bool $reminder,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($contractId, $template, $party, $occurredAt);
    }
}
