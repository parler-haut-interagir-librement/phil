<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Messenger;

use Phil\SearchConsole\Exception\InvalidCredentials;
use Phil\SearchConsole\Exception\InvalidQuery;
use Phil\SearchConsole\Exception\RequestFailed;
use Phil\SearchConsole\Exception\TokenRefused;
use Phil\SearchConsoleBundle\Application\CopyReport;
use Phil\SearchConsoleBundle\Application\DailyCopy;
use Phil\SearchConsoleBundle\Application\Message\CopySearchConsole;
use Phil\SearchConsoleBundle\Domain\Exception\SearchConsoleBundleException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Copies the property a message names. What another try cannot mend — a property no longer configured, a key Google
 * refuses or a consent withdrawn, a refusal Google does not ask to retry — fails the message for good; a quota spent or
 * Google out of reach lets Messenger try again.
 */
final readonly class CopySearchConsoleHandler
{
    public function __construct(
        private DailyCopy $copy,
    ) {
    }

    public function __invoke(CopySearchConsole $message): CopyReport
    {
        try {
            return $this->copy->copy($message->property);
        } catch (SearchConsoleBundleException|InvalidCredentials|InvalidQuery|TokenRefused $refused) {
            throw new UnrecoverableMessageHandlingException($refused->getMessage(), previous: $refused);
        } catch (RequestFailed $failed) {
            if ($failed->isRetryable()) {
                throw $failed;
            }

            throw new UnrecoverableMessageHandlingException($failed->getMessage(), previous: $failed);
        }
    }
}
