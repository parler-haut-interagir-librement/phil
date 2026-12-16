<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Http;

use Phil\VerificationMarks\Exception\ChallengeNotFound;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Exception\MarkNotFound;
use Phil\VerificationMarks\Exception\NotAllowed;
use Phil\VerificationMarks\Exception\ProofNotFound;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;
use Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Why a form was refused, as the page tells it: a message of the domain `phil_verification_marks` and its HTTP status.
 * The message never repeats what the exception says, which names identifiers and addresses for the logs.
 */
final readonly class Refusal
{
    public const string DOMAIN = 'phil_verification_marks';

    private function __construct(
        public string $message,
        public int $status,
    ) {
    }

    /**
     * @param Throwable $exception an exception of the library or of the bundle; any other reads as an invalid value
     */
    public static function of(Throwable $exception): self
    {
        return match (true) {
            $exception instanceof ProofNotFound => new self('refused.proof_not_found', Response::HTTP_UNPROCESSABLE_ENTITY),
            $exception instanceof ProofUnreachable => new self('refused.unreachable', Response::HTTP_UNPROCESSABLE_ENTITY),
            $exception instanceof ChallengeNotFound => new self('refused.challenge', Response::HTTP_CONFLICT),
            $exception instanceof MarkLimitReached => new self('refused.limit', Response::HTTP_CONFLICT),
            $exception instanceof StandingMarkExists => new self('refused.exists', Response::HTTP_CONFLICT),
            $exception instanceof MarkNotFound => new self('refused.mark_not_found', Response::HTTP_NOT_FOUND),
            $exception instanceof NotAllowed => new self('refused.not_allowed', Response::HTTP_FORBIDDEN),
            default => new self('refused.invalid', Response::HTTP_UNPROCESSABLE_ENTITY),
        };
    }

    public static function untrusted(): self
    {
        return new self('refused.untrusted', Response::HTTP_FORBIDDEN);
    }

    public static function unknownMember(): self
    {
        return new self('refused.unknown_member', Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
