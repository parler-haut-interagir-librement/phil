<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Worker;

use Phil\Bench\Exception\WorkerFailed;
use Phil\Bench\Measurement;
use Phil\Bench\Tests\Unit\Fixture\ScriptedWorker;
use Phil\Bench\Variant;
use Phil\Bench\Worker\Message;
use Phil\Bench\Worker\RequestHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Message::class)]
#[CoversClass(RequestHandler::class)]
final class MessageTest extends TestCase
{
    public function testAVariantAndAMeasurementComeBackAsTheyWere(): void
    {
        $variant = new Variant('f', 'C', 'm', 'é', 1, 2, 3, ['g', 'h'], ['b'], ['a']);
        $handler = new RequestHandler(new ScriptedWorker(['f' => [$variant, $variant]], [42]));

        $described = Message::decode($handler->handle(Message::decode(Message::encode(['file' => 'f']))));
        $measured = Message::decode($handler->handle(Message::decode(Message::encode(['variant' => $variant]))));

        self::assertEquals([$variant, $variant], array_map(static fn (Message $message): Variant => $message->variant(), $described->objects('variants')));
        self::assertEquals(new Measurement(42, 1, 1024), $measured->object('measurement')->measurement());
        self::assertFalse($measured->has('error'));
    }

    public function testAnErrorIsAnsweredWithItsPlace(): void
    {
        $answer = Message::decode(new RequestHandler(new ScriptedWorker([], []))->handle(Message::decode('{"file":"gone"}')));

        self::assertMatchesRegularExpression('/^RuntimeException: Unreadable: gone \(.+ScriptedWorker\.php:\d+\)$/', $answer->string('error'));
    }

    public function testAByteThatIsNotUtf8DoesNotLoseTheMessage(): void
    {
        self::assertSame("a\u{FFFD}b", Message::decode(Message::encode(['error' => "a\xFFb"]))->string('error'));
    }

    /**
     * @param callable(): mixed $read
     */
    #[DataProvider('invalidMessages')]
    public function testAnInvalidMessageIsRefused(string $expected, callable $read): void
    {
        $this->expectExceptionObject(new WorkerFailed($expected));

        $read();
    }

    /**
     * @return iterable<string, array{string, callable(): mixed}>
     */
    public static function invalidMessages(): iterable
    {
        yield 'not JSON' => ['The message is not JSON: Syntax error', static fn (): Message => Message::decode('{')];
        yield 'not an object' => ['The message is not a JSON object.', static fn (): Message => Message::decode('1')];
        yield 'no string' => ['The message has no valid "a".', static fn (): string => Message::decode('{"a":1}')->string('a')];
        yield 'no integer' => ['The message has no valid "a".', static fn (): int => Message::decode('{"a":"1"}')->int('a')];
        yield 'no object' => ['The message has no valid "a".', static fn (): Message => Message::decode('{"a":1}')->object('a')];
        yield 'missing' => ['The message has no valid "b".', static fn (): string => Message::decode('{"a":1}')->string('b')];
    }
}
