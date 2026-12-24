<?php

declare(strict_types=1);

namespace Phil\AiBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\AiBundle\Infrastructure\Replicate\ReplicateImageClient;
use Phil\AiBundle\Infrastructure\Replicate\ReplicateImageConverter;
use Phil\AiBundle\Infrastructure\Replicate\ReplicatePlatformFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Exception\InvalidArgumentException;
use Symfony\AI\Platform\Exception\RuntimeException;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\Result\BinaryResult;
use Symfony\AI\Platform\Result\InMemoryRawResult;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

#[CoversClass(ReplicatePlatformFactory::class)]
#[CoversClass(ReplicateImageClient::class)]
#[CoversClass(ReplicateImageConverter::class)]
final class ReplicatePlatformTest extends TestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR";

    public function testAPredictionIsCreatedAndItsImageFetched(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options];

            return 1 === \count($requests)
                ? new JsonMockResponse(['status' => 'succeeded', 'output' => ['https://replicate.delivery/xezq/out-0.webp', 'https://replicate.delivery/xezq/out-1.webp']])
                : new MockResponse("RIFF\x24\0\0\0WEBPVP8 ", ['response_headers' => ['content-type' => 'image/webp']]);
        });

        $result = new ReplicatePlatformFactory($http, wait: 30)->create('r8-member')->invoke('black-forest-labs/flux-schnell', 'A red dragon', ['aspect_ratio' => '16:9', 'stream' => true])->getResult();

        self::assertInstanceOf(BinaryResult::class, $result);
        self::assertSame(["RIFF\x24\0\0\0WEBPVP8 ", 'image/webp'], [$result->getContent(), $result->getMimeType()]);
        self::assertSame(['POST', 'https://api.replicate.com/v1/models/black-forest-labs/flux-schnell/predictions'], [$requests[0][0], $requests[0][1]]);
        self::assertSame('{"input":{"prompt":"A red dragon","aspect_ratio":"16:9"}}', $requests[0][2]['body']);
        $headers = $requests[0][2]['headers'] ?? null;
        self::assertIsArray($headers);
        self::assertContains('Authorization: Bearer r8-member', $headers);
        self::assertContains('Prefer: wait=30', $headers);
        self::assertSame(35.0, $requests[0][2]['timeout']);
        self::assertSame(['GET', 'https://replicate.delivery/xezq/out-0.webp', 0], [$requests[1][0], $requests[1][1], $requests[1][2]['max_redirects']]);
    }

    public function testASingleOutputAndAMissingTypeAreRead(): void
    {
        $converter = new ReplicateImageConverter(new MockHttpClient([new MockResponse(self::PNG)]));

        $result = $converter->convert(new InMemoryRawResult(['status' => 'succeeded', 'output' => 'https://cdn.replicate.delivery/a.png']));

        self::assertInstanceOf(BinaryResult::class, $result);
        self::assertSame([self::PNG, 'image/png'], [$result->getContent(), $result->getMimeType()]);
        self::assertTrue($converter->supports(new Model('any')));
        self::assertNull($converter->getTokenUsageExtractor());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function images(): iterable
    {
        yield 'PNG' => [self::PNG, 'image/png'];
        yield 'JPEG' => ["\xff\xd8\xff\xe0", 'image/jpeg'];
        yield 'GIF 87a' => ['GIF87a', 'image/gif'];
        yield 'GIF 89a' => ['GIF89a', 'image/gif'];
        yield 'WebP' => ["RIFF\x24\0\0\0WEBPVP8 ", 'image/webp'];
        yield 'AVIF' => ["\0\0\0\x20ftypavif\0\0\0\0", 'image/avif'];
        yield 'AVIF sequence' => ["\0\0\0\x20ftypavis\0\0\0\0", 'image/avif'];
    }

    #[DataProvider('images')]
    public function testTheTypeComesFromTheBytesWhateverIsAnnounced(string $bytes, string $type): void
    {
        $result = $this->fetched($bytes, 'text/html');

        self::assertInstanceOf(BinaryResult::class, $result);
        self::assertSame([$bytes, $type], [$result->getContent(), $result->getMimeType()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notImages(): iterable
    {
        yield 'HTML' => ['<script>alert(1)</script>', 'text/html'];
        yield 'HTML announced as PNG' => ['<script>alert(1)</script>', 'image/png'];
        yield 'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'image/svg+xml'];
        yield 'a signature cut short' => [substr(self::PNG, 0, 7), 'image/png'];
        yield 'a signature further on' => [' '.self::PNG, 'image/png'];
        yield 'a RIFF that is a sound' => ["RIFF\x24\0\0\0WAVEfmt ", 'image/webp'];
        yield 'WEBP without RIFF' => ["\0\0\0\0\0\0\0\0WEBP", 'image/webp'];
        yield 'an MP4 video' => ["\0\0\0\x20ftypisom", 'image/avif'];
        yield 'nothing' => ['', 'image/png'];
    }

    #[DataProvider('notImages')]
    public function testWhatIsNoRasterImageIsRefused(string $bytes, string $announced): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The Replicate prediction gave no PNG, JPEG, GIF, WebP or AVIF image.');

        $this->fetched($bytes, $announced);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function unusablePredictions(): iterable
    {
        yield 'failed' => [['status' => 'failed', 'error' => 'NSFW'], 'The Replicate prediction did not succeed: failed.'];
        yield 'still running' => [['status' => 'processing'], 'The Replicate prediction did not succeed: processing.'];
        yield 'no status' => [[], 'The Replicate prediction did not succeed: no status.'];
        yield 'no output' => [['status' => 'succeeded', 'output' => []], 'The Replicate prediction has no image address.'];
        yield 'not an address' => [['status' => 'succeeded', 'output' => 'not a url'], 'The Replicate prediction gave no valid image address.'];
        yield 'another host' => [['status' => 'succeeded', 'output' => 'https://example.com/a.png'], 'An image is fetched from replicate.delivery only, over HTTPS.'];
        yield 'a look-alike host' => [['status' => 'succeeded', 'output' => 'https://evilreplicate.delivery/a.png'], 'An image is fetched from replicate.delivery only, over HTTPS.'];
        yield 'plain HTTP' => [['status' => 'succeeded', 'output' => 'http://replicate.delivery/a.png'], 'An image is fetched from replicate.delivery only, over HTTPS.'];
    }

    /**
     * @param array<string, mixed> $prediction
     */
    #[DataProvider('unusablePredictions')]
    public function testAnUnusablePredictionIsRefusedWithoutFetchingAnything(array $prediction, string $message): void
    {
        $http = new MockHttpClient(static fn (): never => throw new LogicException('Nothing is fetched.'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new ReplicateImageConverter($http)->convert(new InMemoryRawResult($prediction));
    }

    public function testAnImageTooLargeOrUnavailableIsRefused(): void
    {
        $prediction = new InMemoryRawResult(['status' => 'succeeded', 'output' => 'https://replicate.delivery/a.png']);

        try {
            new ReplicateImageConverter(new MockHttpClient([new MockResponse(["\xff\xd8", "\xff\xe0"])]), 3)->convert($prediction);
            self::fail('An image past the bound was read.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The image is larger than 3 bytes.', $runtimeException->getMessage());
        }

        self::assertSame("\xff\xd8\xff", $this->content(new ReplicateImageConverter(new MockHttpClient([new MockResponse("\xff\xd8\xff")]), 3)->convert($prediction)));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The image could not be fetched: HTTP 404.');
        new ReplicateImageConverter(new MockHttpClient([new MockResponse('', ['http_code' => 404])]))->convert($prediction);
    }

    public function testADownloadPastTheBoundIsStopped(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->expects($this->once())->method('cancel');

        $chunk = self::createStub(ChunkInterface::class);
        $chunk->method('getContent')->willReturn('abcd');

        $stream = self::createStub(ResponseStreamInterface::class);
        $stream->method('valid')->willReturn(true);
        $stream->method('current')->willReturn($chunk);

        $http = self::createStub(HttpClientInterface::class);
        $http->method('request')->willReturn($response);
        $http->method('stream')->willReturn($stream);

        $this->expectException(RuntimeException::class);
        new ReplicateImageConverter($http, 3)->convert(new InMemoryRawResult(['status' => 'succeeded', 'output' => 'https://replicate.delivery/a.png']));
    }

    public function testTheClientTakesAModelNameAndAPromptAsText(): void
    {
        $client = new ReplicateImageClient(new MockHttpClient(), 'r8');

        self::assertTrue($client->supports(new Model('stability-ai/sdxl')));
        self::assertTrue($client->supports(new Model('a/b.c-d_e')));
        self::assertFalse($client->supports(new Model('sdxl')));
        self::assertFalse($client->supports(new Model('../v1/x')));
        self::assertFalse($client->supports(new Model('Owner/model')));
        self::assertFalse($client->supports(new Model("a/b\n")));
        self::assertFalse($client->supports(new Model('a/b/c')));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A Replicate image model takes the prompt as text.');
        $client->request(new Model('a/b'), ['messages' => []]);
    }

    public function testTheWaitIsBounded(): void
    {
        self::assertInstanceOf(ReplicateImageClient::class, new ReplicateImageClient(new MockHttpClient(), 'r8', 1));
        self::assertInstanceOf(ReplicateImageClient::class, new ReplicateImageClient(new MockHttpClient(), 'r8', 60));

        foreach ([0, 61] as $wait) {
            try {
                new ReplicateImageClient(new MockHttpClient(), 'r8', $wait);
                self::fail((string) $wait);
            } catch (InvalidArgumentException $invalidArgumentException) {
                self::assertSame(\sprintf('Replicate waits 1 to 60 seconds for a prediction; got %d.', $wait), $invalidArgumentException->getMessage());
            }
        }
    }

    private function fetched(string $bytes, string $announced): ResultInterface
    {
        $http = new MockHttpClient([new MockResponse($bytes, ['response_headers' => ['content-type' => $announced]])]);

        return new ReplicateImageConverter($http)->convert(new InMemoryRawResult(['status' => 'succeeded', 'output' => 'https://replicate.delivery/a.png']));
    }

    private function content(mixed $result): string
    {
        self::assertInstanceOf(BinaryResult::class, $result);

        return $result->getContent();
    }
}
