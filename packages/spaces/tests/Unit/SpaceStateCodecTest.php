<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidSpaceState;
use Phil\Spaces\ModuleState;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Phil\Spaces\SpaceStateCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpaceStateCodec::class)]
#[CoversClass(InvalidSpaceState::class)]
final class SpaceStateCodecTest extends TestCase
{
    public function testAStateComesBackAsItWasWritten(): void
    {
        $state = new SpaceState(
            new SpaceRef('group', 'g/42 é'),
            7,
            ['forum' => new ModuleState(true, ['slow_mode' => true, 'per_page' => 10, 'welcome' => 'Bienvenue / à tous']), 'gone' => new ModuleState(false)],
            ['polls', 'forum'],
            ['forum.post' => ['member', 'organizer'], 'forum.moderate' => []],
        );

        $json = SpaceStateCodec::encode($state);

        self::assertSame('{"format":1,"space":{"kind":"group","id":"g/42 é"},"version":7,"modules":{"forum":{"enabled":true,"settings":{"slow_mode":true,"per_page":10,"welcome":"Bienvenue / à tous"}},"gone":{"enabled":false,"settings":{}}},"tabs":["polls","forum"],"roles":{"forum.post":["member","organizer"],"forum.moderate":[]}}', $json);
        self::assertEquals($state, SpaceStateCodec::decode($json));
    }

    public function testAnEmptyStateIsWrittenWithObjects(): void
    {
        $state = SpaceState::empty(new SpaceRef('organization', '1'));
        $json = SpaceStateCodec::encode($state);

        self::assertSame('{"format":1,"space":{"kind":"organization","id":"1"},"version":0,"modules":{},"tabs":[],"roles":{}}', $json);
        self::assertEquals($state, SpaceStateCodec::decode($json));
    }

    public function testTheBoundsHoldExactly(): void
    {
        $modules = [];

        foreach (range(1, 256) as $i) {
            $modules['m'.$i] = ['enabled' => true, 'settings' => []];
        }

        $settings = [];

        foreach (range(1, 64) as $i) {
            $settings['s'.$i] = 'x';
        }

        $settings['s1'] = str_repeat('é', 10_000);

        $modules['m1']['settings'] = $settings;
        $roles = [];

        foreach (range(1, 1024) as $i) {
            $roles['m1.p'.$i] = [];
        }

        $roles['m1.p1'] = array_map(static fn (int $i): string => 'r'.$i, range(1, 32));
        $state = SpaceStateCodec::decode(self::document(['modules' => $modules, 'tabs' => array_keys($modules), 'roles' => $roles]));

        self::assertCount(256, $state->modules);
        self::assertCount(64, $state->modules['m1']->settings);
        self::assertSame(str_repeat('é', 10_000), $state->modules['m1']->settings['s1']);
        self::assertCount(256, $state->tabOrder);
        self::assertCount(1024, $state->roles);
        self::assertCount(32, $state->roles['m1.p1']);
    }

    public function testADocumentTooLargeIsRefusedBeforeDecoding(): void
    {
        $this->expectException(InvalidSpaceState::class);
        $this->expectExceptionMessageIsOrContains('A space state is at most 1048576 bytes.');

        SpaceStateCodec::decode(str_repeat(' ', 1_048_577));
    }

    public function testADocumentOfTheLargestSizeIsDecoded(): void
    {
        $json = self::document();
        $json .= str_repeat(' ', 1_048_576 - \strlen($json));

        self::assertSame(1_048_576, \strlen($json));
        self::assertSame(0, SpaceStateCodec::decode($json)->version);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedDocuments(): iterable
    {
        yield 'not JSON' => ['{', 'A space state is a JSON document: Syntax error'];
        yield 'too deep' => ['{"format":1,"space":{"kind":"group","id":"1"},"version":0,"modules":{"a":{"enabled":true,"settings":{"s":[1]}}},"tabs":[],"roles":{}}', 'A space state is a JSON document: Maximum stack depth exceeded'];
        yield 'a list' => ['[1]', 'The space state is a JSON object.'];
        yield 'a number' => ['1', 'The space state is a JSON object.'];
        yield 'an unknown key' => [self::document(['extra' => 1]), 'The space state takes only: format, space, version, modules, tabs, roles.'];
        yield 'no format' => [self::without('format'), 'The space state has no "format".'];
        yield 'another format' => [self::document(['format' => 2]), 'The space state is not of format 1.'];
        yield 'format as text' => [self::document(['format' => '1']), 'The space state is not of format 1.'];
        yield 'space a list' => [self::document(['space' => ['group', '1']]), 'The space is a JSON object.'];
        yield 'space extra key' => [self::document(['space' => ['kind' => 'group', 'id' => '1', 'x' => 1]]), 'The space takes only: kind, id.'];
        yield 'space without id' => [self::document(['space' => ['kind' => 'group']]), 'The space has no "id".'];
        yield 'kind a number' => [self::document(['space' => ['kind' => 1, 'id' => '1']]), 'The kind of the space is a text.'];
        yield 'id a number' => [self::document(['space' => ['kind' => 'group', 'id' => 1]]), 'The space identifier is a text.'];
        yield 'bad kind' => [self::document(['space' => ['kind' => 'Group', 'id' => '1']]), 'The kind of space "Group" is refused'];
        yield 'negative version' => [self::document(['version' => -1]), 'The version of a space state is a whole number from 0.'];
        yield 'version a text' => [self::document(['version' => '1']), 'The version of a space state is a whole number from 0.'];
        yield 'modules a list' => [self::document(['modules' => [1]]), 'The modules is a JSON object.'];
        yield 'module bad name' => [self::document(['modules' => ['Forum' => ['enabled' => true, 'settings' => []]]]), 'The module "Forum" is refused'];
        yield 'module a list' => [self::document(['modules' => ['forum' => [true]]]), 'The module "forum" is a JSON object.'];
        yield 'module extra key' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => [], 'x' => 1]]]), 'The module "forum" takes only: enabled, settings.'];
        yield 'module without settings' => [self::document(['modules' => ['forum' => ['enabled' => true]]]), 'The module "forum" has no "settings".'];
        yield 'enabled a number' => [self::document(['modules' => ['forum' => ['enabled' => 1, 'settings' => []]]]), 'The module "forum" is enabled true or false.'];
        yield 'settings a list' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => [1]]]]), 'The settings of "forum" is a JSON object.'];
        yield 'setting bad name' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => ['Slow' => true]]]]), 'The setting "Slow" is refused'];
        yield 'setting a float' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => ['n' => 1.5]]]]), 'The setting "n" of "forum" is a yes or no, a whole number or a text.'];
        yield 'setting null' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => ['n' => null]]]]), 'The setting "n" of "forum" is a yes or no, a whole number or a text.'];
        yield 'setting too long' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => ['t' => str_repeat('a', 10_001)]]]]), 'The setting "t" of "forum" is a text of at most 10000 characters.'];
        yield 'too many settings' => [self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => array_fill_keys(array_map(static fn (int $i): string => 's'.$i, range(1, 65)), true)]]]), 'A module keeps at most 64 settings.'];
        yield 'too many modules' => [self::document(['modules' => array_fill_keys(array_map(static fn (int $i): string => 'm'.$i, range(1, 257)), ['enabled' => true, 'settings' => []])]), 'A space state keeps at most 256 modules.'];
        yield 'module number key' => ['{"format":1,"space":{"kind":"group","id":"1"},"version":0,"modules":{"1":{"enabled":true,"settings":{}}},"tabs":[],"roles":{}}', 'The module "1" is refused'];
        yield 'setting number key' => ['{"format":1,"space":{"kind":"group","id":"1"},"version":0,"modules":{"a":{"enabled":true,"settings":{"1":true}}},"tabs":[],"roles":{}}', 'The setting "1" is refused'];
        yield 'roles number key' => ['{"format":1,"space":{"kind":"group","id":"1"},"version":0,"modules":{},"tabs":[],"roles":{"1":[]}}', 'The permission "1" is refused'];
        yield 'tabs an object' => [self::document(['tabs' => ['a' => 'forum']]), 'The tabs of a space state are a list of at most 256 modules.'];
        yield 'tabs a text' => [self::document(['tabs' => 'forum']), 'The tabs of a space state are a list of at most 256 modules.'];
        yield 'too many tabs' => [self::document(['tabs' => array_map(static fn (int $i): string => 'm'.$i, range(1, 257))]), 'The tabs of a space state are a list of at most 256 modules.'];
        yield 'tab a number' => [self::document(['tabs' => [1]]), 'A tab is a text.'];
        yield 'tab bad name' => [self::document(['tabs' => ['Forum']]), 'The module "Forum" is refused'];
        yield 'tab twice' => [self::document(['tabs' => ['forum', 'forum']]), 'The tabs of a space state name each module once.'];
        yield 'roles a list' => [self::document(['roles' => [['member']]]), 'The roles is a JSON object.'];
        yield 'roles bad permission' => [self::document(['roles' => ['forum' => []]]), 'The permission "forum" is refused'];
        yield 'roles not a list' => [self::document(['roles' => ['forum.post' => 'member']]), 'The roles of "forum.post" are a list of at most 32 roles.'];
        yield 'roles an object' => [self::document(['roles' => ['forum.post' => ['a' => 'member']]]), 'The roles of "forum.post" are a list of at most 32 roles.'];
        yield 'too many roles' => [self::document(['roles' => ['forum.post' => array_map(static fn (int $i): string => 'r'.$i, range(1, 33))]]), 'The roles of "forum.post" are a list of at most 32 roles.'];
        yield 'role a number' => [self::document(['roles' => ['forum.post' => [1]]]), 'A role is a text.'];
        yield 'role bad name' => [self::document(['roles' => ['forum.post' => ['Member']]]), 'The role "Member" is refused'];
        yield 'role twice' => [self::document(['roles' => ['forum.post' => ['member', 'member']]]), 'The roles of "forum.post" name each role once.'];
        yield 'too many role choices' => [self::document(['roles' => array_fill_keys(array_map(static fn (int $i): string => 'forum.p'.$i, range(1, 1025)), [])]), 'A space state chooses the roles of at most 1024 permissions.'];
    }

    #[DataProvider('refusedDocuments')]
    public function testADocumentIsReadStrictly(string $json, string $message): void
    {
        $this->expectException(InvalidSpaceState::class);
        $this->expectExceptionMessageIsOrContains($message);

        SpaceStateCodec::decode($json);
    }

    public function testAnUnpairedSurrogateIsRefusedAsJson(): void
    {
        $json = str_replace('"VALUE"', '"\udc00"', self::document(['modules' => ['forum' => ['enabled' => true, 'settings' => ['t' => 'VALUE']]]]));

        $this->expectException(InvalidSpaceState::class);

        SpaceStateCodec::decode($json);
    }

    /**
     * @param array<string, mixed> $replace
     */
    private static function document(array $replace = []): string
    {
        return json_encode([...self::base(), ...$replace], \JSON_THROW_ON_ERROR);
    }

    private static function without(string $key): string
    {
        $base = self::base();
        unset($base[$key]);
        $base['other'] = 1;

        return json_encode($base, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function base(): array
    {
        return ['format' => 1, 'space' => ['kind' => 'group', 'id' => '1'], 'version' => 0, 'modules' => (object) [], 'tabs' => [], 'roles' => (object) []];
    }
}
