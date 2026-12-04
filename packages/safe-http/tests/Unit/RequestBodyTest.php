<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Tests\Unit;

use Phil\SafeHttp\Exception\InvalidLimits;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\RequestBody;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(RequestBody::class)]
#[CoversClass(RequestBodyTooLarge::class)]
final class RequestBodyTest extends TestCase
{
    public function testABodyUnderTheCeilingIsReadWhole(): void
    {
        self::assertSame('{"id":1}', RequestBody::read($this->request('{"id":1}'), 1024));
    }

    public function testAnEmptyBodyIsEmpty(): void
    {
        self::assertSame('', RequestBody::read($this->request(''), 1));
    }

    public function testABodyOfTheCeilingItselfIsRead(): void
    {
        self::assertSame(str_repeat('a', 4096), RequestBody::read($this->request(str_repeat('a', 4096), '4096'), 4096));
    }

    public function testABodyOneBytePastTheCeilingIsRefusedAfterOneBytePastIt(): void
    {
        $stream = $this->stream(str_repeat('a', 100));

        try {
            RequestBody::read($this->request($stream), 10);
            self::fail('A body past the ceiling was read.');
        } catch (RequestBodyTooLarge $requestBodyTooLarge) {
            self::assertSame('The body of the request holds more than 10 bytes.', $requestBodyTooLarge->getMessage());
            self::assertSame(10, $requestBodyTooLarge->maxBytes);
            self::assertInstanceOf(SafeHttpException::class, $requestBodyTooLarge);
        }

        self::assertSame(11, ftell($stream), 'The stream is read to one byte past the ceiling and no further.');
    }

    public function testABodyOfExactlyOneBytePastTheCeilingIsRefused(): void
    {
        $this->expectException(RequestBodyTooLarge::class);

        RequestBody::read($this->request('abcdefghijk'), 10);
    }

    public function testABodyLongerThanItsHeaderSaysIsStillBounded(): void
    {
        $this->expectExceptionObject(RequestBodyTooLarge::read(10));

        RequestBody::read($this->request(str_repeat('a', 50), '5'), 10);
    }

    public function testADeclaredLengthPastTheCeilingIsRefusedWithoutReading(): void
    {
        $stream = $this->stream('short');

        try {
            RequestBody::read($this->request($stream, '11'), 10);
            self::fail('A declared length past the ceiling was read.');
        } catch (RequestBodyTooLarge $requestBodyTooLarge) {
            self::assertSame('The Content-Length of the request declares more than 10 bytes.', $requestBodyTooLarge->getMessage());
            self::assertSame(10, $requestBodyTooLarge->maxBytes);
        }

        self::assertSame(0, ftell($stream));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function declaredPastTheCeiling(): iterable
    {
        yield 'one more' => ['11', 10];
        yield 'longer' => ['100', 99];
        yield 'same digits, larger' => ['5', 4];
        yield 'leading zeros' => ['0005', 4];
        yield 'longer than an integer' => ['99999999999999999999999999', 67_108_864];
    }

    #[DataProvider('declaredPastTheCeiling')]
    public function testEachDeclaredLengthPastTheCeilingIsRefused(string $length, int $maxBytes): void
    {
        $this->expectExceptionObject(RequestBodyTooLarge::declared($maxBytes));

        RequestBody::read($this->request('a', $length), $maxBytes);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function declaredWithinOrNothing(): iterable
    {
        yield 'the ceiling' => ['4', 4];
        yield 'same digits, smaller' => ['3', 4];
        yield 'shorter' => ['9', 10];
        yield 'leading zeros, smaller' => ['0003', 4];
        yield 'zero' => ['0', 4];
        yield 'zeros only' => ['000', 4];
        yield 'negative' => ['-1000', 4];
        yield 'letters before' => ['x1000', 4];
        yield 'letters after' => ['1000x', 4];
        yield 'line break after' => ["1000\n", 4];
        yield 'space before' => [' 1000', 4];
        yield 'empty' => ['', 4];
    }

    #[DataProvider('declaredWithinOrNothing')]
    public function testADeclaredLengthWithinTheCeilingOrOfOtherCharactersLeavesTheReadToDecide(string $length, int $maxBytes): void
    {
        self::assertSame('a', RequestBody::read($this->request('a', $length), $maxBytes));
    }

    public function testTheBoundsOfTheCeilingThemselvesAreAllowed(): void
    {
        self::assertSame('a', RequestBody::read($this->request('a'), 1));
        self::assertSame('a', RequestBody::read($this->request('a'), Limits::MAX_BYTES));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function ceilingsOutOfBounds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'past the limit' => [Limits::MAX_BYTES + 1];
    }

    #[DataProvider('ceilingsOutOfBounds')]
    public function testACeilingOutOfBoundsIsRefused(int $maxBytes): void
    {
        $this->expectExceptionObject(InvalidLimits::outOfRange('The bytes of a request body', $maxBytes, 1, 67_108_864));

        RequestBody::read($this->request('a'), $maxBytes);
    }

    public function testABodyAlreadyReadAsTextIsReadAgainWithinTheCeiling(): void
    {
        $request = $this->request('{"id":1}');
        $request->getContent();

        self::assertSame('{"id":1}', RequestBody::read($request, 8));
    }

    /**
     * @param resource|string $content
     */
    private function request(mixed $content, ?string $length = null): Request
    {
        $server = null === $length ? [] : ['CONTENT_LENGTH' => $length];

        return Request::create('https://example.com/webhook', 'POST', [], [], [], $server, $content);
    }

    /**
     * @return resource
     */
    private function stream(string $content): mixed
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
