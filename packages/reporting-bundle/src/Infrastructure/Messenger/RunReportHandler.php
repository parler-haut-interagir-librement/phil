<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Messenger;

use Phil\ReportingBundle\Application\Contract\JobStore;
use Phil\ReportingBundle\Application\Exception\ExportFailed;
use Phil\ReportingBundle\Application\Message\RunReport;
use Phil\ReportingBundle\Application\Report\ReportRunner;
use Phil\ReportingBundle\Domain\Exception\ReportingException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Runs the job of a `RunReport`. A failure of the bundle — a job gone, an unknown report, format or delivery, too
 * many rows — is never retried, and the job is forgotten with its recipients; anything else, a mail server out of
 * reach or an export that could not be written (`ExportFailed`, a full disk), is left for Messenger to retry with the
 * job still kept. A Mailer transport past the limit of its own rate limiter, the `rate_limiter` of a Mailer transport,
 * throws a `RecoverableMessageHandlingException` whose delay is the limiter's: Messenger runs the job again once the
 * limiter allows it, whatever its retry strategy.
 */
final readonly class RunReportHandler
{
    public function __construct(
        private ReportRunner $runner,
        private JobStore $jobs,
    ) {
    }

    public function __invoke(RunReport $message): void
    {
        try {
            $this->runner->run($message->job);
        } catch (RateLimitExceededException $rateLimitExceeded) {
            $delay = (int) ceil(((float) $rateLimitExceeded->getRetryAfter()->format('U.u') - microtime(true)) * 1000);

            throw new RecoverableMessageHandlingException('The rate limit of the mail transport is exceeded.', 0, $rateLimitExceeded, max(0, $delay));
        } catch (ExportFailed $exportFailed) {
            // A full disk passes: the job stays for a retry, which exports again.
            throw $exportFailed;
        } catch (ReportingException $reportingException) {
            $this->jobs->remove($message->job);

            throw new UnrecoverableMessageHandlingException($reportingException->getMessage(), $reportingException->getCode(), previous: $reportingException);
        }
    }
}
