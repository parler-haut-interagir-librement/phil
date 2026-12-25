<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit\Format;

use Phil\CreationDisclosure\CreationDisclosure;
use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\Credits;
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Format\CreditsJson;
use Phil\Credits\Internal\Reader;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\Role;
use Phil\Credits\Tests\Unit\AssertsInvalidCredits;
use Phil\Credits\Tests\Unit\Works;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CreditsJson::class)]
#[CoversClass(Reader::class)]
final class CreditsJsonTest extends TestCase
{
    use AssertsInvalidCredits;

    public function testTheCreditsAreReadBackTheSame(): void
    {
        $full = Works::full()
            ->withGroup(Works::with(Works::by(Contributor::person('A', 'B', 'https://a.example/'), Role::named(LocalizedText::of(['en' => 'x']), Relator::Artist)))->groups[0])
            ->withRights(Rights::toConfirm('Ann', 2020, LocalizedText::of(['en' => 'x'])));

        self::assertEquals($full, CreditsJson::decode(CreditsJson::encode($full)));
        self::assertEquals(Works::full(), CreditsJson::decode(CreditsJson::encode(Works::full())));
        self::assertEquals(Credits::of(), CreditsJson::decode(CreditsJson::encode(Credits::of())));
    }

    public function testTheStoredForm(): void
    {
        self::assertSame('{"rights":{"status":"to-confirm"},"groups":[],"attributions":[]}', CreditsJson::encode(Credits::of(disclosure: CreationDisclosure::of())));
        self::assertSame(
            '{"rights":{"status":"reserved","holder":"Ann","year":2027},"groups":[{"id":"writing","heading":"writing","showRoles":true,"credits":['
            .'{"kind":"person","name":"Zoé/Ann","url":"https://a.example/","roles":["aut",{"label":{"en":"Lead"},"nearest":"edt"},{"label":{"en":"Tester"}}]}]}],"attributions":[]}',
            CreditsJson::encode(Works::with(Works::by(
                Contributor::person('Zoé/Ann', url: 'https://a.example/'),
                Relator::Author,
                Role::named(LocalizedText::of(['en' => 'Lead']), Relator::Editor),
                Role::named(LocalizedText::of(['en' => 'Tester'])),
            ))->withRights(Rights::reserved('Ann', 2027))),
        );
    }

    /**
     * What PostgreSQL and MySQL do to a JSON column: the keys of each object in another order.
     */
    public function testTheOrderOfTheKeysChangesNothing(): void
    {
        $reverse = static function (mixed $value) use (&$reverse): mixed {
            if (!\is_array($value)) {
                return $value;
            }

            $value = array_map($reverse, $value);

            return array_is_list($value) ? $value : array_reverse($value, true);
        };

        self::assertEquals(Works::full(), CreditsJson::fromArray($reverse(CreditsJson::toArray(Works::full()))));
        self::assertSame(CreditsJson::encode(Works::full()), CreditsJson::encode(CreditsJson::fromArray($reverse(CreditsJson::toArray(Works::full())))));
    }

    /**
     * @param array<array-key, mixed> $change
     */
    #[DataProvider('errors')]
    public function testAnErrorHasItsPlace(array $change, string $path, string $reason): void
    {
        $data = array_replace_recursive([
            'rights' => ['status' => 'to-confirm'],
            'groups' => [[
                'id' => 'a',
                'heading' => 'thanks',
                'showRoles' => true,
                'credits' => [['kind' => 'person', 'name' => 'Ann', 'roles' => ['aut', ['label' => ['en' => 'x']]]]],
            ]],
            'attributions' => [['id' => 'a', 'mention' => 'x', 'rights' => ['status' => 'to-confirm']]],
        ], $change);

        self::assertInvalid($reason, static fn (): Credits => CreditsJson::fromArray($data), $path);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string, string}>
     */
    public static function errors(): iterable
    {
        $credit = static fn (array $change): array => ['groups' => [['credits' => [$change]]]];
        $work = static fn (array $change): array => ['attributions' => [$change]];
        $at = 'groups[0].credits[0]';

        yield 'an unknown key' => [['more' => 1], '', 'an unknown key "more"'];
        yield 'a long unknown key' => [[str_repeat('é', 41) => 1], '', 'an unknown key "'.str_repeat('é', 40).'"'];
        yield 'a key made of digits' => [['5' => 1], '', 'an unknown key "5"'];
        yield 'rights that are text' => [['rights' => 'x'], 'rights', 'not an object'];
        yield 'an unknown state' => [['rights' => ['status' => 'x']], 'rights.status', 'not a known value'];
        yield 'a state that is a number' => [['rights' => ['status' => 1]], 'rights.status', 'not a string'];
        yield 'a holder that is a number' => [['rights' => ['holder' => 1]], 'rights.holder', 'not a string'];
        yield 'a holder that is null' => [['rights' => ['holder' => null]], 'rights.holder', 'not a string'];
        yield 'a year in text' => [['rights' => ['year' => '2020']], 'rights.year', 'not an integer'];
        yield 'a year that is null' => [['rights' => ['year' => null]], 'rights.year', 'not an integer'];
        yield 'a year out of bounds' => [['rights' => ['year' => 0]], 'rights', 'the year of the rights is not from 1 to 9999'];
        yield 'an unknown key of the rights' => [['rights' => ['x' => 1]], 'rights', 'an unknown key "x"'];
        yield 'conditions that are text' => [['rights' => ['conditions' => 'x']], 'rights.conditions', 'not an object'];
        yield 'a licence nobody gave' => [['rights' => ['license' => ['name' => 'x']]], 'rights.license', 'a licence with a status that has none'];
        yield 'a licence on reserved rights' => [['rights' => ['status' => 'reserved', 'holder' => 'x', 'license' => ['name' => 'x']]], 'rights.license', 'a licence with a status that has none'];
        yield 'a licence without a name' => [['rights' => ['status' => 'licensed', 'license' => ['url' => 'x']]], 'rights.license', 'no "name"'];
        yield 'a licence whose name is a number' => [['rights' => ['status' => 'licensed', 'license' => ['name' => 1]]], 'rights.license.name', 'not a string'];
        yield 'a licence with a bad address' => [['rights' => ['status' => 'licensed', 'license' => ['name' => 'x', 'url' => 'x']]], 'rights.license', 'the address of the licence is not an http or https address of 2048 bytes at most'];
        yield 'a licence whose address is a number' => [['rights' => ['status' => 'licensed', 'license' => ['name' => 'x', 'url' => 1]]], 'rights.license.url', 'not a string'];
        yield 'reserved without a holder' => [['rights' => ['status' => 'reserved']], 'rights', 'rights reserved without a holder'];
        yield 'licensed without a licence' => [['rights' => ['status' => 'licensed']], 'rights', 'a licensed work without its licence'];
        yield 'public domain with a holder' => [['rights' => ['status' => 'public-domain', 'holder' => 'x']], 'rights', 'a holder or a year in the public domain'];
        yield 'public domain with a year' => [['rights' => ['status' => 'public-domain', 'year' => 1]], 'rights', 'a holder or a year in the public domain'];

        yield 'groups that are an object' => [['groups' => ['x' => 1]], 'groups', 'not a list'];
        yield 'groups that are text' => [['groups' => 'x'], 'groups', 'not a list'];
        yield 'a group that is text' => [['groups' => ['x']], 'groups[0]', 'not an object'];
        yield 'a second group that is a list' => [['groups' => [1 => ['x']]], 'groups[1]', 'not an object'];
        yield 'a group id that is a number' => [['groups' => [['id' => 1]]], 'groups[0].id', 'not a string'];
        yield 'a bad group id' => [['groups' => [['id' => 'a b']]], 'groups[0]', 'the group id is not an id of letters, digits, dots, dashes and underscores, 64 at most'];
        yield 'an unknown heading' => [['groups' => [['heading' => 'x']]], 'groups[0].heading', 'not a known value'];
        yield 'a heading that is a number' => [['groups' => [['heading' => 1]]], 'groups[0].heading', 'not an object'];
        yield 'a heading without text' => [['groups' => [['heading' => []]]], 'groups[0].heading', 'a text is not in 1 to 50 languages'];
        yield 'showRoles that is a number' => [['groups' => [['showRoles' => 1]]], 'groups[0].showRoles', 'not a boolean'];
        yield 'credits that are text' => [['groups' => [['credits' => 'x']]], 'groups[0].credits', 'not a list'];

        yield 'an unknown kind' => [$credit(['kind' => 'robot']), $at.'.kind', 'not a known value'];
        yield 'a name that is a number' => [$credit(['name' => 1]), $at.'.name', 'not a string'];
        yield 'an empty name' => [$credit(['name' => '']), $at, 'the name is empty'];
        yield 'a sort name that is a number' => [$credit(['sortName' => 1]), $at.'.sortName', 'not a string'];
        yield 'an address that is a number' => [$credit(['url' => 1]), $at.'.url', 'not a string'];
        yield 'an unknown role' => [$credit(['roles' => ['xxx']]), $at.'.roles[0]', 'not a known value'];
        yield 'a role that is a number' => [$credit(['roles' => [1]]), $at.'.roles[0]', 'not an object'];
        yield 'a role without words' => [$credit(['roles' => [1 => ['label' => ['5' => 'x']]]]), $at.'.roles[1].label', 'an unknown key "5"'];
        yield 'words that are a number' => [$credit(['roles' => [1 => ['label' => ['en' => 1]]]]), $at.'.roles[1].label.en', 'not a string'];
        yield 'words under a long key' => [$credit(['roles' => [1 => ['label' => [str_repeat('é', 41) => 1]]]]), $at.'.roles[1].label.'.str_repeat('é', 40), 'not a string'];
        yield 'an unknown nearest role' => [$credit(['roles' => [1 => ['nearest' => 'xxx']]]), $at.'.roles[1].nearest', 'not a known value'];
        yield 'a role twice' => [$credit(['roles' => [1 => 'aut']]), $at, 'a credit has the same role twice'];
        yield 'a note that is null' => [$credit(['note' => null]), $at.'.note', 'not an object'];

        yield 'an attribution id that is a number' => [$work(['id' => 1]), 'attributions[0].id', 'not a string'];
        yield 'a mention that is a number' => [$work(['mention' => 1]), 'attributions[0].mention', 'not a string'];
        yield 'an empty mention' => [$work(['mention' => ' ']), 'attributions[0]', 'the credit line is empty'];
        yield 'rights of a work' => [$work(['rights' => ['status' => 'x']]), 'attributions[0].rights.status', 'not a known value'];
        yield 'a title that is a number' => [$work(['title' => 1]), 'attributions[0].title', 'not a string'];
        yield 'an address of a work that is a number' => [$work(['url' => 1]), 'attributions[0].url', 'not a string'];
        yield 'changes in no language' => [$work(['changes' => ['?' => 'x']]), 'attributions[0].changes', 'a text is not under a language tag such as "en" or "fr-CA"'];

        yield 'a disclosure that is null' => [['disclosure' => null], 'disclosure', 'not an object'];
        yield 'a disclosure with a key made of digits' => [['disclosure' => ['5' => 'x']], 'disclosure', 'an unknown key "5"'];
    }

    public function testAnUnknownDisclosure(): void
    {
        try {
            CreditsJson::fromArray(['rights' => ['status' => 'to-confirm'], 'groups' => [], 'attributions' => [], 'disclosure' => ['smell' => 'x']]);
            self::fail('The disclosure was accepted.');
        } catch (InvalidCredits $invalidCredits) {
            self::assertSame('disclosure', $invalidCredits->path);
            self::assertStringEndsNotWith('.', $invalidCredits->reason);
        }
    }

    public function testEveryRequiredKey(): void
    {
        $valid = CreditsJson::toArray(Credits::of());

        foreach (array_keys($valid) as $key) {
            self::assertInvalid(\sprintf('no "%s"', $key), static fn (): Credits => CreditsJson::fromArray(array_diff_key($valid, [$key => true])));
        }

        self::assertInvalid('not an object', static fn (): Credits => CreditsJson::fromArray('x'));
        self::assertInvalid('no "rights"', static fn (): Credits => CreditsJson::fromArray([]));
    }

    public function testATextThatIsNotJson(): void
    {
        self::assertInvalid('the stored credits are not JSON: Syntax error', static fn (): Credits => CreditsJson::decode('{'));
    }

    public function testTheDepth(): void
    {
        self::assertInvalid('not an object', static fn (): Credits => CreditsJson::decode(str_repeat('[', 11).'1'.str_repeat(']', 11)));
        self::assertInvalid('the stored credits are not JSON: Maximum stack depth exceeded', static fn (): Credits => CreditsJson::decode(str_repeat('[', 12).'1'.str_repeat(']', 12)));
    }

    public function testTheSize(): void
    {
        $json = CreditsJson::encode(Credits::of());
        $limit = 16 * 1024 * 1024;

        self::assertEquals(Credits::of(), CreditsJson::decode(str_pad($json, $limit)));
        self::assertInvalid('the stored credits are larger than 16777216 bytes', static fn (): Credits => CreditsJson::decode(str_pad($json, $limit + 1)));

        $conditions = LocalizedText::of(['en' => str_repeat('"', 500), 'fr' => str_repeat('"', 500), 'de' => str_repeat('"', 500), 'it' => str_repeat('"', 500)]);
        $works = array_map(static fn (int $id): Attribution => Attribution::of((string) $id, 'x', Rights::toConfirm(null, null, $conditions)), range(1, 5000));
        self::assertInvalid('the stored credits are larger than 16777216 bytes', static fn (): string => CreditsJson::encode(Credits::of(null, [], $works)));
    }
}
