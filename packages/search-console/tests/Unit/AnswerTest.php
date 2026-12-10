<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Tests\Unit;

use DateTimeImmutable;
use Phil\SearchConsole\Answer;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Answer::class)]
#[CoversClass(UnreadableAnswer::class)]
final class AnswerTest extends TestCase
{
    public function testEachFieldIsReadWithItsType(): void
    {
        $answer = Answer::decode('test', '{"text":"a","number":1.5,"integer":2,"count":"12","big":9007199254740993,"float":3.0,"zero":0.0,"flag":true,"at":"2026-12-05T10:00:00.5+01:00","list":["a","b"],"objects":[{"a":1},{}],"object":{"b":"c"},"null":null}');

        self::assertSame('test', $answer->endpoint);
        self::assertSame('a', $answer->string('text'));
        self::assertSame('a', $answer->optionalString('text'));
        self::assertNull($answer->optionalString('null'));
        self::assertNull($answer->optionalString('absent'));
        self::assertSame(1.5, $answer->number('number'));
        self::assertSame(2.0, $answer->number('integer'));
        self::assertSame(2, $answer->count('integer'));
        self::assertSame(12, $answer->count('count'));
        self::assertSame(9_007_199_254_740_993, $answer->count('big'));
        self::assertSame(3, $answer->count('float'));
        self::assertSame(0, $answer->count('zero'));
        self::assertSame(0, $answer->count('absent'));
        self::assertNull($answer->optionalCount('absent'));
        self::assertNull($answer->optionalCount('null'));
        self::assertSame(12, $answer->optionalCount('count'));
        self::assertTrue($answer->flag('flag'));
        self::assertFalse($answer->flag('absent'));
        self::assertEquals(new DateTimeImmutable('2026-12-05T09:00:00.5Z'), $answer->optionalInstant('at'));
        self::assertNull($answer->optionalInstant('absent'));
        self::assertSame(['a', 'b'], $answer->strings('list'));
        self::assertSame([], $answer->strings('absent'));
        self::assertSame([['a' => 1], []], array_map(static fn (Answer $object): array => $object->fields, $answer->objects('objects')));
        self::assertSame('test', $answer->objects('objects')[0]->endpoint);
        self::assertSame([], $answer->objects('absent'));
        self::assertSame('c', $answer->object('object')->string('b'));
        self::assertSame('test', $answer->object('object')->endpoint);
        self::assertSame([], $answer->object('absent')->fields);
        self::assertSame([], Answer::decode('test', '[]')->fields);
        self::assertSame([], Answer::decode('test', '{}')->fields);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notObjects(): iterable
    {
        yield 'a list' => ['[1]'];
        yield 'a number' => ['1'];
        yield 'text' => ['"a"'];
    }

    #[DataProvider('notObjects')]
    public function testAnAnswerIsAnObject(string $body): void
    {
        $this->expectException(UnreadableAnswer::class);
        $this->expectExceptionMessageIsOrContains('The answer to test cannot be read: it is not a JSON object.');

        Answer::decode('test', $body);
    }

    public function testAnAnswerTooDeepIsNoJson(): void
    {
        $this->expectExceptionMessageIsOrContains('The answer to test cannot be read: it is not JSON.');

        Answer::decode('test', str_repeat('{"a":', 32).'1'.str_repeat('}', 32));
    }

    public function testAnAnswerThirtyTwoDeepIsRead(): void
    {
        self::assertArrayHasKey('a', Answer::decode('test', str_repeat('{"a":', 31).'1'.str_repeat('}', 31))->fields);
    }

    /**
     * @return iterable<string, array{string, callable(Answer): mixed, string}>
     */
    public static function wrongFields(): iterable
    {
        yield 'text' => ['{"a":1}', static fn (Answer $answer): mixed => $answer->string('a'), '"a" is not text'];
        yield 'absent text' => ['{}', static fn (Answer $answer): mixed => $answer->string('a'), '"a" is not text'];
        yield 'optional text' => ['{"a":[]}', static fn (Answer $answer): mixed => $answer->optionalString('a'), '"a" is not text'];
        yield 'number' => ['{"a":"1"}', static fn (Answer $answer): mixed => $answer->number('a'), '"a" is not a number'];
        yield 'absent number' => ['{}', static fn (Answer $answer): mixed => $answer->number('a'), '"a" is not a number'];
        yield 'negative count' => ['{"a":-1}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'negative float count' => ['{"a":-1.0}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'fractional count' => ['{"a":1.5}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'huge count' => ['{"a":1e18}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'count of letters' => ['{"a":"12a"}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'count with a line' => ['{"a":"12\n"}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'count of nineteen digits' => ['{"a":"1234567890123456789"}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'count that is true' => ['{"a":true}', static fn (Answer $answer): mixed => $answer->count('a'), '"a" is not a count'];
        yield 'flag' => ['{"a":"true"}', static fn (Answer $answer): mixed => $answer->flag('a'), '"a" is not true or false'];
        yield 'instant without zone' => ['{"a":"2026-12-05T10:00:00"}', static fn (Answer $answer): mixed => $answer->optionalInstant('a'), '"a" is not an RFC 3339 instant'];
        yield 'instant with a line' => ['{"a":"2026-12-05T10:00:00Z\n"}', static fn (Answer $answer): mixed => $answer->optionalInstant('a'), '"a" is not an RFC 3339 instant'];
        yield 'instant before text' => ['{"a":"x2026-12-05T10:00:00Z"}', static fn (Answer $answer): mixed => $answer->optionalInstant('a'), '"a" is not an RFC 3339 instant'];
        yield 'instant out of range' => ['{"a":"2026-13-45T99:99:99Z"}', static fn (Answer $answer): mixed => $answer->optionalInstant('a'), '"a" is not an RFC 3339 instant'];
        yield 'list that is an object' => ['{"a":{"b":1}}', static fn (Answer $answer): mixed => $answer->strings('a'), '"a" is not a list'];
        yield 'list that is text' => ['{"a":"b"}', static fn (Answer $answer): mixed => $answer->objects('a'), '"a" is not a list'];
        yield 'list of numbers' => ['{"a":[1]}', static fn (Answer $answer): mixed => $answer->strings('a'), '"a" holds a value that is not text'];
        yield 'list of lists' => ['{"a":[[1]]}', static fn (Answer $answer): mixed => $answer->objects('a'), '"a" holds a value that is not an object'];
        yield 'list of text' => ['{"a":["b"]}', static fn (Answer $answer): mixed => $answer->objects('a'), '"a" holds a value that is not an object'];
        yield 'object that is a list' => ['{"a":[1]}', static fn (Answer $answer): mixed => $answer->object('a'), '"a" is not an object'];
        yield 'object that is text' => ['{"a":"b"}', static fn (Answer $answer): mixed => $answer->object('a'), '"a" is not an object'];
    }

    /**
     * @param callable(Answer): mixed $read
     */
    #[DataProvider('wrongFields')]
    public function testAFieldOfTheWrongTypeIsNamed(string $body, callable $read, string $why): void
    {
        $this->expectException(UnreadableAnswer::class);
        $this->expectExceptionMessageIsOrContains('The answer to test cannot be read: '.$why.'.');

        $read(Answer::decode('test', $body));
    }

    public function testAnEmptyListIsAnEmptyObject(): void
    {
        self::assertSame([], Answer::decode('test', '{"a":[[]]}')->objects('a')[0]->fields);
        self::assertSame([], Answer::decode('test', '{"a":[]}')->object('a')->fields);
    }
}
