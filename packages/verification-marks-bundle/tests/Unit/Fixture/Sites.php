<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The web as one test sees it: the answers it gives each address, the addresses asked in order, and a client of
 * phil/safe-http on top whose host names resolve to public addresses of the documentation range, so that no test
 * resolves a name. An address given no answer answers 404.
 */
final class Sites
{
    public const array RESOLVE = [
        'example.com' => '93.184.215.14',
        'www.example.com' => '93.184.215.14',
        'example.org' => '93.184.215.15',
        'site.example.net' => '93.184.215.16',
        'down.example.net' => '93.184.215.17',
    ];

    /** @var list<string> */
    public array $asked = [];

    /** @var array<string, array{string, int, string}|null> by address: the body, the status and the media type, or null for no answer */
    private array $answers = [];

    public function answer(string $url, string $body, int $status = 200, string $type = 'text/html; charset=utf-8'): void
    {
        $this->answers[$url] = [$body, $status, $type];
    }

    /**
     * The address answers nothing: the connection fails.
     */
    public function down(string $url): void
    {
        $this->answers[$url] = null;
    }

    public function client(): SafeHttpClient
    {
        return new SafeHttpClient(new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->asked[] = $method.' '.$url;

            if (!\array_key_exists($url, $this->answers)) {
                return new MockResponse('', ['http_code' => 404]);
            }

            $answer = $this->answers[$url];

            if (null === $answer) {
                return new MockResponse('', ['error' => 'Connection refused.']);
            }

            return new MockResponse($answer[0], ['http_code' => $answer[1], 'response_headers' => ['content-type' => $answer[2]]]);
        }), new Limits(maxRedirects: 3), self::RESOLVE);
    }
}
