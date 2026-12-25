<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Infrastructure\Http;

use Phil\ErrorTracking\CaptureContext;
use Phil\ErrorTracking\Severity;
use Phil\ErrorTracking\Source;
use Phil\ErrorTrackingBundle\Application\SafeCapture;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * Captures the exception a request ended in, with the summary of the request, before the kernel logs it. An
 * exception of a client error — a 404, a 403, see {@see ClientErrors} — is left out unless the configuration asks for
 * it.
 */
final readonly class ExceptionListener
{
    public function __construct(
        private SafeCapture $capture,
        private RequestSummaries $summaries,
        private bool $clientErrors = false,
    ) {
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $throwable = $event->getThrowable();

        if (!$this->clientErrors && ClientErrors::contains($throwable)) {
            return;
        }

        $this->capture->throwable($throwable, new CaptureContext(Source::Http, Severity::Error, $this->summaries->summarize($event->getRequest())));
    }
}
