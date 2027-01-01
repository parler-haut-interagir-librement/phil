<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Http;

use Phil\OwnershipTransfer\Exception\NotAllowed;
use Phil\OwnershipTransfer\Exception\NotOwner;
use Phil\OwnershipTransfer\Exception\OfferLimitReached;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\Exception\RecipientRefused;
use Phil\OwnershipTransfer\Exception\RoleRefused;
use Phil\OwnershipTransfer\Exception\TransferNotPending;
use Phil\OwnershipTransfer\Exception\TransferPending;
use Symfony\Component\HttpFoundation\Response;

/**
 * Why a form was refused, as the page tells it: a message of the domain `phil_ownership_transfer` and its HTTP status.
 * The message never repeats what the library's exception says, which names identifiers for the logs.
 */
final readonly class Refusal
{
    public const string DOMAIN = 'phil_ownership_transfer';

    private function __construct(
        public string $message,
        public int $status,
    ) {
    }

    public static function of(OwnershipTransferExceptionInterface $exception): self
    {
        return match (true) {
            $exception instanceof TransferPending => new self('refused.pending', Response::HTTP_CONFLICT),
            $exception instanceof OfferLimitReached => new self('refused.offer_limit', Response::HTTP_CONFLICT),
            $exception instanceof TransferNotPending => new self('refused.not_pending', Response::HTTP_CONFLICT),
            $exception instanceof RecipientRefused => new self('refused.recipient', Response::HTTP_UNPROCESSABLE_ENTITY),
            $exception instanceof RoleRefused => new self('refused.role', Response::HTTP_UNPROCESSABLE_ENTITY),
            $exception instanceof NotOwner, $exception instanceof NotAllowed => new self('refused.not_allowed', Response::HTTP_FORBIDDEN),
            default => new self('refused.invalid', Response::HTTP_UNPROCESSABLE_ENTITY),
        };
    }

    public static function untrusted(): self
    {
        return new self('refused.untrusted', Response::HTTP_FORBIDDEN);
    }

    public static function unknownRecipient(): self
    {
        return new self('refused.unknown_recipient', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public static function toSelf(): self
    {
        return new self('refused.to_self', Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
