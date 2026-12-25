<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Exception;

use Phil\NewsletterBundle\Domain\Exception\NewsletterException;
use RuntimeException;
use Throwable;

/**
 * A message the mail transport refused, thrown for Messenger to try again. It holds the id of the message, the class of
 * the failure and its code — a server's reply code —, never its words nor the failure itself: a server's reply and
 * Symfony's own errors quote the address, which Messenger would log with every attempt.
 */
final class MailNotSent extends RuntimeException implements NewsletterException
{
    public static function because(string $message, Throwable $failure): self
    {
        $code = (int) $failure->getCode();

        return new self(\sprintf('The message "%s" was not sent: %s, code %d.', $message, $failure::class, $code), $code);
    }
}
