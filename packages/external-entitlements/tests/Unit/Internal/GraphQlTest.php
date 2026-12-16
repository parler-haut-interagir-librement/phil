<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Internal;

use Phil\ExternalEntitlements\Internal\GraphQl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(GraphQl::class)]
final class GraphQlTest extends TestCase
{
    public function testTheWholeDataIsGiven(): void
    {
        $data = ['viewer' => ['login' => 'ph-il'], 'rateLimit' => ['remaining' => 4999]];
        $client = new MockHttpClient(new MockResponse(json_encode(['data' => $data], \JSON_THROW_ON_ERROR)));

        self::assertSame($data, new GraphQl($client, 'https://api.example.com/graphql', [], 1.0, 'source', 'Platform')->query('{ viewer { login } }', []));
    }
}
