<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Tests\Unit\Infrastructure;

use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\IndexnowBundle\Infrastructure\Http\KeyFileController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(KeyFileController::class)]
final class KeyFileControllerTest extends TestCase
{
    private const string KEY = '0123456789abcdef';

    private KeyFileController $controller;

    protected function setUp(): void
    {
        $indexNow = new IndexNow([new Site('example.org', new Key(self::KEY))], new HttpSubmissionSender(new MockHttpClient()));
        $this->controller = new KeyFileController($indexNow);
    }

    public function testTheKeyFileIsPlainTextKeptADay(): void
    {
        $response = ($this->controller)(Request::create('https://example.org/'.self::KEY.'.txt'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::KEY, $response->getContent());
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('max-age=86400, public', $response->headers->get('Cache-Control'));
    }

    public function testAnotherHostAnswersNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        ($this->controller)(Request::create('https://other.example/'.self::KEY.'.txt'));
    }
}
