<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Functional\App;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The server of the lists, as FrameworkBundle's mock HTTP client asks it.
 */
final class ListServer
{
    public function __invoke(string $method, string $url): MockResponse
    {
        return TestKernel::TOR === $url ? new MockResponse("192.0.2.0/24\n") : new MockResponse('', ['http_code' => 404]);
    }
}
