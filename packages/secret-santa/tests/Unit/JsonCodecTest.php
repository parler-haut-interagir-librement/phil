<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use JsonException;
use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Exception\InvalidEncoding;
use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Identifier;
use Phil\SecretSanta\JsonCodec;
use Phil\SecretSanta\Pair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonCodec::class)]
#[CoversClass(InvalidEncoding::class)]
#[UsesClass(Constraints::class)]
#[UsesClass(Draw::class)]
#[UsesClass(Identifier::class)]
#[UsesClass(Pair::class)]
final class JsonCodecTest extends TestCase
{
    public function testADrawRoundTrips(): void
    {
        $codec = new JsonCodec();
        $draw = new Draw(['zoé' => '10', '10' => 'a/b', 'a/b' => 'zoé']);
        $json = $codec->encodeDraw($draw);

        self::assertSame('{"v":1,"pairs":[["10","a/b"],["a/b","zoé"],["zoé","10"]]}', $json);
        self::assertEquals($draw, $codec->decodeDraw($json));
    }

    public function testRulesRoundTrip(): void
    {
        $codec = new JsonCodec();
        $rules = Constraints::none()->forbid('a', 'b')->forbid('7', 'c')->keepApart('d', 'e', 'f')->keepApart('g', 'h');
        $json = $codec->encodeConstraints($rules);

        self::assertSame('{"v":1,"forbidden":[["a","b"],["7","c"]],"apart":[["d","e","f"],["g","h"]]}', $json);
        self::assertEquals($rules, $codec->decodeConstraints($json));
        self::assertSame('{"v":1,"forbidden":[],"apart":[]}', $codec->encodeConstraints(Constraints::none()));
        self::assertEquals(Constraints::none(), $codec->decodeConstraints('{"apart":[],"v":1,"forbidden":[]}'));
    }

    public function testReadsUpToItsLimit(): void
    {
        $json = '{"v":1,"pairs":[["a","b"],["b","a"]]}'.str_repeat(' ', 219);
        self::assertSame(256, \strlen($json));
        self::assertCount(2, new JsonCodec(256)->decodeDraw($json));

        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains('The codec reads at most 256 bytes.');
        new JsonCodec(256)->decodeDraw($json.' ');
    }

    public function testTheLimitHasBounds(): void
    {
        self::assertInstanceOf(JsonCodec::class, new JsonCodec(16_777_216));

        foreach ([255, 16_777_217] as $limit) {
            try {
                new JsonCodec($limit);
                self::fail('The limit is out of bounds.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('A codec reads from 256 to 16,777,216 bytes.', $invalidInput->getMessage());
            }
        }
    }

    public function testTheDefaultLimitReadsAFullDraw(): void
    {
        $receivers = [];

        for ($i = 0; $i < Draw::MAX_PARTICIPANTS; ++$i) {
            $receivers[str_pad((string) $i, 255, 'x')] = str_pad((string) (($i + 1) % Draw::MAX_PARTICIPANTS), 255, 'x');
        }

        $codec = new JsonCodec();
        $json = $codec->encodeDraw(new Draw($receivers));

        self::assertGreaterThan(500_000, \strlen($json));
        self::assertCount(Draw::MAX_PARTICIPANTS, $codec->decodeDraw($json));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDraws(): iterable
    {
        yield 'not JSON' => ['{', 'The value is not the JSON of a draw.'];
        yield 'too deep' => ['{"v":1,"pairs":[[["a"],"b"]]}', 'The value is not the JSON of a draw.'];
        yield 'not an object' => ['1', 'The value is not the JSON of a draw.'];
        yield 'a missing field' => ['{"v":1}', 'A draw holds exactly the fields pairs, v.'];
        yield 'an unknown field' => ['{"v":1,"pairs":[],"x":1}', 'A draw holds exactly the fields pairs, v.'];
        yield 'another version' => ['{"v":2,"pairs":[["a","b"],["b","a"]]}', 'The draw is of another version.'];
        yield 'a version as a string' => ['{"v":"1","pairs":[["a","b"],["b","a"]]}', 'The draw is of another version.'];
        yield 'pairs as an object' => ['{"v":1,"pairs":{"a":"b","b":"a"}}', 'The field "pairs" is a list.'];
        yield 'pairs as a string' => ['{"v":1,"pairs":"a"}', 'The field "pairs" is a list.'];
        yield 'a pair as an object' => ['{"v":1,"pairs":[{"g":"a","r":"b"},["b","a"]]}', 'The field "pairs" is a list.'];
        yield 'a pair of three' => ['{"v":1,"pairs":[["a","b","c"],["b","a"]]}', 'Each entry of "pairs" is a giver and a receiver.'];
        yield 'a pair of one' => ['{"v":1,"pairs":[["a"],["b","a"]]}', 'Each entry of "pairs" is a giver and a receiver.'];
        yield 'a number' => ['{"v":1,"pairs":[["a",2],["2","a"]]}', 'The field "pairs" holds lists of identifiers.'];
        yield 'a gift to oneself' => ['{"v":1,"pairs":[["a","a"],["b","b"]]}', 'Nobody gives a gift to themselves.'];
        yield 'a giver twice' => ['{"v":1,"pairs":[["a","b"],["b","a"],["a","c"]]}', 'Every participant gives exactly one gift.'];
        yield 'one participant' => ['{"v":1,"pairs":[]}', 'Give from 2 to 1000 participants.'];
    }

    #[DataProvider('invalidDraws')]
    public function testRefusesADraw(string $json, string $message): void
    {
        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains($message);

        new JsonCodec()->decodeDraw($json);
    }

    public function testKeepsTheCauseOfARefusal(): void
    {
        try {
            new JsonCodec()->decodeDraw('{"v":1,"pairs":[["a","a"],["b","b"]]}');
            self::fail('The draw is refused.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(InvalidInput::class, $invalidEncoding->getPrevious());
            self::assertSame(0, $invalidEncoding->getCode());
        }

        try {
            new JsonCodec()->decodeDraw('{');
            self::fail('The JSON is refused.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(JsonException::class, $invalidEncoding->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidRules(): iterable
    {
        yield 'not JSON' => ['[', 'The value is not the JSON of a set of rules.'];
        yield 'a missing field' => ['{"v":1,"forbidden":[]}', 'A set of rules holds exactly the fields apart, forbidden, v.'];
        yield 'another version' => ['{"v":0,"forbidden":[],"apart":[]}', 'The set of rules is of another version.'];
        yield 'apart as a string' => ['{"v":1,"forbidden":[],"apart":"a"}', 'The field "apart" is a list.'];
        yield 'a group as a string' => ['{"v":1,"forbidden":[],"apart":["a"]}', 'The field "apart" is a list.'];
        yield 'a group of numbers' => ['{"v":1,"forbidden":[],"apart":[[1,2]]}', 'The field "apart" holds lists of identifiers.'];
        yield 'a group of one' => ['{"v":1,"forbidden":[],"apart":[["a"]]}', 'Give from 2 to 1000 participants.'];
        yield 'a forbidden pair of three' => ['{"v":1,"forbidden":[["a","b","c"]],"apart":[]}', 'Each entry of "forbidden" is a giver and a receiver.'];
        yield 'an empty identifier' => ['{"v":1,"forbidden":[["a",""]],"apart":[]}', 'A participant identifier is 1 to 255 bytes of UTF-8 without control characters.'];
    }

    #[DataProvider('invalidRules')]
    public function testRefusesRules(string $json, string $message): void
    {
        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains($message);

        new JsonCodec()->decodeConstraints($json);
    }

    public function testRefusesMoreRulesThanAllowed(): void
    {
        $groups = [];

        for ($i = 0; $i <= Constraints::MAX_RULES / 2; ++$i) {
            $groups[] = ['a'.$i, 'b'.$i];
        }

        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains('A set of rules holds at most 100000 forbidden pairs and group memberships.');

        new JsonCodec(16_777_216)->decodeConstraints(json_encode(['v' => 1, 'forbidden' => [], 'apart' => $groups], \JSON_THROW_ON_ERROR));
    }
}
