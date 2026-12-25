<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Mailer;

use Closure;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * An email whose refusal must not fail what sends it: the refusal is logged, by the class and the code of its
 * exception. Its message is left out, since the mail server often repeats the address there. Any other error, such as
 * one of the database, is thrown.
 */
final readonly class MailAttempt
{
    public function __construct(
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param Closure(): mixed      $send
     * @param string                $what    what the email carries, as the log names it, without any address
     * @param array<string, string> $context
     *
     * @return bool whether the email was accepted
     */
    public function send(Closure $send, string $what, array $context = []): bool
    {
        try {
            $send();
        } catch (MailerException|MimeException $refused) {
            $this->logger?->error('{what} was not sent: {error}, code {code}.', [...$context, 'what' => $what, 'error' => $refused::class, 'code' => $refused->getCode()]);

            return false;
        }

        return true;
    }
}
