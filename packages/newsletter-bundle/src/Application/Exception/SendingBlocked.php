<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Exception;

use Phil\MailAuthCheck\Finding;
use Phil\MailAuthCheck\Status;
use Phil\NewsletterBundle\Application\Sending\SendingVerdict;
use Phil\NewsletterBundle\Domain\Exception\NewsletterException;
use RuntimeException;

/**
 * A send run that is not resumed, because its sender profile does not say who sends, or because receivers would not
 * trust its mail. The verdict says what to fix.
 */
final class SendingBlocked extends RuntimeException implements NewsletterException
{
    public function __construct(
        string $message,
        public readonly SendingVerdict $verdict,
    ) {
        parent::__construct($message);
    }

    public static function unidentified(SendingVerdict $verdict): self
    {
        return new self(SenderNotIdentified::of($verdict->profile)->getMessage(), $verdict);
    }

    public static function unauthenticated(SendingVerdict $verdict): self
    {
        $failures = array_filter($verdict->findings, static fn (Finding $finding): bool => Status::Fail === $finding->status);

        return new self(\sprintf(
            'The sender profile "%s" cannot send: %s',
            $verdict->profile,
            implode(' ', array_map(static fn (Finding $finding): string => $finding->message, $failures)),
        ), $verdict);
    }
}
