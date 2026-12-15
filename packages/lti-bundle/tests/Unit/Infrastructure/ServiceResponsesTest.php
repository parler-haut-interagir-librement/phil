<?php

declare(strict_types=1);

namespace Phil\LtiBundle\Tests\Unit\Infrastructure;

use Phil\LtiBundle\Infrastructure\Controller\ServiceResponses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The body of a call to the services of the platform: read up to its bound, never past it (audit P-61).
 */
#[CoversClass(ServiceResponses::class)]
final class ServiceResponsesTest extends TestCase
{
    public function testALongBodyIsNotReadPastItsBound(): void
    {
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, '{"label":"'.str_repeat('a', 4 * ServiceResponses::MAX_BODY).'"}');

        self::assertNull(ServiceResponses::body(Request::create('/', 'POST', content: $stream)));
        self::assertSame(ServiceResponses::MAX_BODY + 1, ftell($stream));
    }

    public function testABodyIsReadUpToItsBound(): void
    {
        $atBound = '{"label":"'.str_repeat('a', ServiceResponses::MAX_BODY - 12).'"}';
        self::assertSame(ServiceResponses::MAX_BODY, \strlen($atBound));

        self::assertSame(['label' => str_repeat('a', ServiceResponses::MAX_BODY - 12)], ServiceResponses::body(Request::create('/', 'POST', content: $atBound)));
        self::assertNull(ServiceResponses::body(Request::create('/', 'POST', content: $atBound.' ')));
    }

    public function testOnlyAJsonObjectIsABody(): void
    {
        foreach (['empty' => '', 'list' => '[1]', 'number' => '1', 'broken' => '{"a":', 'too deep' => str_repeat('{"a":', 16).'1'.str_repeat('}', 16)] as $name => $content) {
            self::assertNull(ServiceResponses::body(Request::create('/', 'POST', content: $content)), $name);
        }

        self::assertSame(['a' => 1], ServiceResponses::body(Request::create('/', 'POST', content: '{"a":1}')));
        self::assertIsArray(ServiceResponses::body(Request::create('/', 'POST', content: str_repeat('{"a":', 15).'1'.str_repeat('}', 15))), 'Fifteen objects deep is the deepest body.');
    }
}
