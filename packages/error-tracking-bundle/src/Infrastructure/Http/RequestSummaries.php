<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Infrastructure\Http;

use Phil\ErrorTracking\RequestSummary;
use Phil\IpAnonymizer\Contract\IpAnonymizer;
use Symfony\Component\HttpFoundation\Request;

/**
 * The summary of a Symfony request: its method, its address, its route, its headers each joined on one line, and the
 * client's address through the anonymizer. The body is never read; the summary keeps a few headers only, with those
 * the application names.
 */
final readonly class RequestSummaries
{
    /**
     * @param list<string> $extraHeaders the names of the headers kept beside the default ones
     */
    public function __construct(
        private IpAnonymizer $anonymizer,
        private array $extraHeaders = [],
    ) {
    }

    public function summarize(Request $request): RequestSummary
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = implode(', ', array_filter($values, \is_string(...)));
        }

        $route = $request->attributes->get('_route');

        return RequestSummary::anonymized($request->getMethod(), $request->getUri(), \is_string($route) ? $route : null, $headers, $request->getClientIp(), $this->anonymizer, $this->extraHeaders);
    }
}
