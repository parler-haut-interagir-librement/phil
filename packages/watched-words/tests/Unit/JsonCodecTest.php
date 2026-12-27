<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use JsonException;
use Phil\WatchedWords\Action;
use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Exception\InvalidEncoding;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\JsonCodec;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonCodec::class)]
#[CoversClass(InvalidEncoding::class)]
#[UsesClass(Action::class)]
#[UsesClass(Evasion::class)]
#[UsesClass(InvalidInput::class)]
#[UsesClass(Folder::class)]
#[UsesClass(WatchedWord::class)]
#[UsesClass(WatchList::class)]
final class JsonCodecTest extends TestCase
{
    private const string EMPTY = '{"v":1,"evasion":{"leetspeak":true,"repeats":true,"lookalikes":true},"allowed":[],"entries":[]}';

    public function testAListRoundTrips(): void
    {
        $list = new WatchList([
            new WatchedWord('a', 'zoé', Action::Block),
            new WatchedWord('b', 'faq', Action::Link, 'https://example.com/a/b'),
            new WatchedWord('c', '\d+/\d+', Action::Hold, null, PatternKind::Regex, true),
        ], ['scunthorpe'], new Evasion(true, false, true));
        $codec = new JsonCodec();
        $json = $codec->encode($list);

        self::assertSame(
            '{"v":1,"evasion":{"leetspeak":true,"repeats":false,"lookalikes":true},"allowed":["scunthorpe"],"entries":['
            .'{"id":"a","pattern":"zoé","kind":"words","action":"block","argument":null,"caseSensitive":false},'
            .'{"id":"b","pattern":"faq","kind":"words","action":"link","argument":"https://example.com/a/b","caseSensitive":false},'
            .'{"id":"c","pattern":"\\\d+/\\\d+","kind":"regex","action":"hold","argument":null,"caseSensitive":true}]}',
            $json,
        );
        self::assertEquals($list, $codec->decode($json));
        self::assertSame(self::EMPTY, $codec->encode(new WatchList()));
        self::assertEquals(new WatchList([], [], new Evasion(false, true, false)), $codec->decode('{"entries":[],"allowed":[],"v":1,"evasion":{"repeats":true,"lookalikes":false,"leetspeak":false}}'));
    }

    public function testSpacedLettersAreWrittenOnlyWhenOn(): void
    {
        $list = new WatchList([], [], new Evasion(spacedLetters: true));
        $json = new JsonCodec()->encode($list);

        self::assertSame('{"v":1,"evasion":{"leetspeak":true,"repeats":true,"lookalikes":true,"spacedLetters":true},"allowed":[],"entries":[]}', $json);
        self::assertEquals($list, new JsonCodec()->decode($json));
        self::assertFalse(new JsonCodec()->decode(self::EMPTY)->evasion->spacedLetters);
    }

    public function testReadsUpToItsLimit(): void
    {
        $json = self::EMPTY.str_repeat(' ', 128 - \strlen(self::EMPTY));
        self::assertCount(0, new JsonCodec(128)->decode($json));

        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains('The codec reads at most 128 bytes.');
        new JsonCodec(128)->decode($json.' ');
    }

    public function testReadsFourMegabytesByDefault(): void
    {
        $json = self::EMPTY.str_repeat(' ', 4_000_000 - \strlen(self::EMPTY));
        self::assertCount(0, new JsonCodec()->decode($json));

        $this->expectException(InvalidEncoding::class);
        new JsonCodec()->decode($json.' ');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'too small' => [63];
        yield 'too large' => [64_000_001];
    }

    #[DataProvider('invalidLimits')]
    public function testRefusesLimitsOutOfBounds(int $limit): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The codec reads from 64 bytes to 64,000,000 bytes.');
        new JsonCodec($limit);
    }

    public function testAcceptsTheWidestLimits(): void
    {
        self::assertCount(0, new JsonCodec(64_000_000)->decode(self::EMPTY));
        $this->expectException(InvalidEncoding::class);
        new JsonCodec(64)->decode(self::EMPTY);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidLists(): iterable
    {
        $entry = '{"id":"a","pattern":"x","kind":"words","action":"flag","argument":null,"caseSensitive":false}';
        $wrap = static fn (string $entries, string $allowed = '[]'): string => '{"v":1,"evasion":{"leetspeak":true,"repeats":true,"lookalikes":true},"allowed":'.$allowed.',"entries":'.$entries.'}';

        yield 'not JSON' => ['{', 'The watch list is not JSON: Syntax error'];
        yield 'too deep' => [$wrap('[[[[[[1]]]]]]'), 'The watch list is not JSON: Maximum stack depth exceeded'];
        yield 'just too deep' => [$wrap('[[[[[1]]]]]'), 'The watch list is not JSON: Maximum stack depth exceeded'];
        yield 'deepest read' => [$wrap('[[[[1]]]]'), 'An entry is a JSON object.'];
        yield 'a list' => ['[1]', 'The watch list is a JSON object.'];
        yield 'an empty list' => ['[]', 'The watch list is a JSON object.'];
        yield 'a string' => ['"x"', 'The watch list is a JSON object.'];
        yield 'missing field' => ['{"v":1}', 'The watch list holds exactly the fields v, evasion, allowed, entries.'];
        yield 'unknown field' => [substr($wrap('[]'), 0, -1).',"x":1}', 'The watch list holds exactly the fields v, evasion, allowed, entries.'];
        yield 'other version' => [str_replace('"v":1', '"v":2', $wrap('[]')), 'The codec reads version 1 of a watch list.'];
        yield 'version as text' => [str_replace('"v":1', '"v":"1"', $wrap('[]')), 'The codec reads version 1 of a watch list.'];
        yield 'evasion field missing' => [str_replace(',"lookalikes":true', '', $wrap('[]')), 'The evasion settings holds exactly the fields leetspeak, repeats, lookalikes, spacedLetters.'];
        yield 'evasion not an object' => [str_replace('{"leetspeak":true,"repeats":true,"lookalikes":true}', '1', $wrap('[]')), 'The evasion settings'];
        yield 'spaced letters not boolean' => [str_replace('"lookalikes":true', '"lookalikes":true,"spacedLetters":1', $wrap('[]')), 'The field "spacedLetters" is true or false.'];
        yield 'evasion not boolean' => [str_replace('"repeats":true', '"repeats":1', $wrap('[]')), 'The field "repeats" is true or false.'];
        yield 'leetspeak not boolean' => [str_replace('"leetspeak":true', '"leetspeak":null', $wrap('[]')), 'The field "leetspeak" is true or false.'];
        yield 'lookalikes not boolean' => [str_replace('"lookalikes":true', '"lookalikes":"yes"', $wrap('[]')), 'The field "lookalikes" is true or false.'];
        yield 'entries an object' => [$wrap('{"a":1}'), 'The field "entries" is a JSON array.'];
        yield 'entries a string' => [$wrap('"x"'), 'The field "entries" is a JSON array.'];
        yield 'allowed an object' => [$wrap('[]', '{"a":"x"}'), 'The field "allowed" is a JSON array.'];
        yield 'allowed not text' => [$wrap('[]', '[1]'), 'The field "An allowed word" is a string.'];
        yield 'entry not an object' => [$wrap('[1]'), 'An entry is a JSON object.'];
        yield 'entry field missing' => [$wrap('[{"id":"a"}]'), 'An entry holds exactly the fields id, pattern, kind, action, argument, caseSensitive.'];
        yield 'unknown kind' => [$wrap('['.str_replace('"words"', '"glob"', $entry).']'), 'An entry holds an unknown kind or action.'];
        yield 'unknown action' => [$wrap('['.str_replace('"flag"', '"ban"', $entry).']'), 'An entry holds an unknown kind or action.'];
        yield 'kind not text' => [$wrap('['.str_replace('"words"', '1', $entry).']'), 'The field "kind" is a string.'];
        yield 'action not text' => [$wrap('['.str_replace('"flag"', 'true', $entry).']'), 'The field "action" is a string.'];
        yield 'id not text' => [$wrap('['.str_replace('"a"', '7', $entry).']'), 'The field "id" is a string.'];
        yield 'pattern not text' => [$wrap('['.str_replace('"x"', '[]', $entry).']'), 'The field "pattern" is a string.'];
        yield 'argument not text' => [$wrap('['.str_replace('null', '1', $entry).']'), 'The field "argument" is a string.'];
        yield 'case not boolean' => [$wrap('['.str_replace('false', '0', $entry).']'), 'The field "caseSensitive" is true or false.'];
        yield 'invalid entry' => [$wrap('['.str_replace('"x"', '"*"', $entry).']'), 'The watch list holds an invalid value: A words pattern holds at least one letter or digit besides its stars.'];
        yield 'invalid argument' => [$wrap('['.str_replace('null', '"x"', $entry).']'), 'The watch list holds an invalid value: The action "flag" takes no argument.'];
        yield 'twice the same entry' => [$wrap('['.$entry.','.$entry.']'), 'The watch list holds an invalid value: Two entries share the identifier "a".'];
    }

    #[DataProvider('invalidLists')]
    public function testRefusesWhatIsNotAWatchList(string $json, string $message): void
    {
        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains($message);
        new JsonCodec()->decode($json);
    }

    public function testKeepsTheCause(): void
    {
        try {
            new JsonCodec()->decode('{');
            self::fail('The JSON was accepted.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(JsonException::class, $invalidEncoding->getPrevious());
            self::assertSame(0, $invalidEncoding->getCode());
        }

        try {
            new JsonCodec()->decode(str_replace('"entries":[]', '"entries":[{"id":"-","pattern":"x","kind":"words","action":"flag","argument":null,"caseSensitive":false}]', self::EMPTY));
            self::fail('The entry was accepted.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(InvalidInput::class, $invalidEncoding->getPrevious());
        }
    }

    public function testAnArgumentIsDecoded(): void
    {
        $list = new JsonCodec()->decode(str_replace('"entries":[]', '"entries":[{"id":"t","pattern":"x","kind":"words","action":"tag","argument":"spoilers","caseSensitive":false}]', self::EMPTY));

        self::assertSame('spoilers', $list->entries[0]->argument);
    }
}
