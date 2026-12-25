<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Phil\CreationDisclosure\CreationDisclosure;
use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\ContributorKind;
use Phil\Credits\Credit;
use Phil\Credits\CreditedContributor;
use Phil\Credits\CreditGroup;
use Phil\Credits\Credits;
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Exception\UnknownEntry;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\Role;
use Phil\Credits\StandardGroup;
use Phil\Credits\Terms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Credits::class)]
#[CoversClass(Credit::class)]
#[CoversClass(CreditGroup::class)]
#[CoversClass(Contributor::class)]
#[CoversClass(CreditedContributor::class)]
#[CoversClass(Role::class)]
#[CoversClass(Attribution::class)]
#[CoversClass(InvalidCredits::class)]
#[CoversClass(UnknownEntry::class)]
final class CreditsTest extends TestCase
{
    use AssertsInvalidCredits;

    public function testARoleComesOnceInACredit(): void
    {
        $tester = Role::named(LocalizedText::of(['en' => 'Playtester', 'fr' => 'Tests de jeu']));
        $same = Role::named(LocalizedText::of(['fr' => 'Tests de jeu', 'en' => 'Playtester']));
        $near = Role::named(LocalizedText::of(['en' => 'Playtester', 'fr' => 'Tests de jeu']), Relator::Consultant);
        $refused = 'a credit has the same role twice';

        self::assertInvalid($refused, static fn (): Credit => Works::by('Ann', Relator::Author, Role::of(Relator::Author)));
        self::assertInvalid($refused, static fn (): Credit => Works::by('Ann', $tester, Relator::Author, $same));
        self::assertCount(4, Works::by('Ann', $tester, $near, Relator::Consultant, Relator::Author)->roles);
    }

    public function testACreditHasTwentyRolesAtMost(): void
    {
        $roles = \array_slice(Relator::cases(), 0, 21);

        self::assertCount(20, Credit::of(Contributor::person('Ann'), \array_slice($roles, 0, 20))->roles);
        self::assertInvalid('a credit has over 20 roles', static fn (): Credit => Credit::of(Contributor::person('Ann'), $roles));
        self::assertSame([], Credit::of(Contributor::person('Ann'))->roles);
    }

    public function testTheWordsOfARole(): void
    {
        $terms = Terms::french();

        self::assertSame('Illustration', Role::of(Relator::Illustrator)->text($terms));
        self::assertSame('Tests', Role::named(LocalizedText::of(['en' => 'Tester', 'fr' => 'Tests']), Relator::Illustrator)->text($terms));
    }

    public function testAGroupKeepsItsOrderAndItsHeading(): void
    {
        $group = CreditGroup::standard(StandardGroup::Writing, [Works::by('Ann')])->with(Works::by('Léo'), Works::by('Sam'));
        $guild = CreditGroup::of('guild', LocalizedText::of(['en' => 'The guild', 'fr' => 'La guilde']), [], false)->with(Works::by('Kim'));

        self::assertSame(['writing', ['Ann', 'Léo', 'Sam'], true], [$group->id, $this->names($group), $group->showRoles]);
        self::assertSame('Écriture', $group->title(Terms::french()));
        self::assertSame(['guild', ['Kim'], false], [$guild->id, $this->names($guild), $guild->showRoles]);
        self::assertSame('La guilde', $guild->title(Terms::french()));
        self::assertInvalid('the group id is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): CreditGroup => CreditGroup::of('a b', StandardGroup::Thanks));
        self::assertTrue(CreditGroup::of('a', StandardGroup::Thanks)->showRoles);
    }

    public function testNamedArgumentsMakeAListOfCredits(): void
    {
        self::assertSame([0, 1], array_keys(CreditGroup::standard(StandardGroup::Thanks)->with(a: Works::by('A'), b: Works::by('B'))->credits));
    }

    public function testTheLimits(): void
    {
        $line = Works::by('Ann');
        $full = array_fill(0, 5000, $line);
        $groups = [CreditGroup::of('a', StandardGroup::Thanks, $full), CreditGroup::of('b', StandardGroup::Thanks, $full)];

        self::assertInvalid('a group has over 5000 credits', static fn (): CreditGroup => $groups[0]->with($line));
        self::assertCount(2, Credits::of(null, $groups)->groups);
        self::assertInvalid('there are over 10000 credits', static fn (): Credits => Credits::of(null, [...$groups, CreditGroup::of('c', StandardGroup::Thanks, [$line])]));

        $many = array_map(static fn (int $id): CreditGroup => CreditGroup::of((string) $id, StandardGroup::Thanks), range(1, 101));
        self::assertCount(100, Credits::of(null, \array_slice($many, 0, 100))->groups);
        self::assertInvalid('there are over 100 groups', static fn (): Credits => Credits::of(null, $many));

        $works = array_map(static fn (int $id): Attribution => Attribution::of((string) $id, 'x'), range(1, 5001));
        self::assertCount(5000, Credits::of(null, [], \array_slice($works, 0, 5000))->attributions);
        self::assertInvalid('there are over 5000 attributions', static fn (): Credits => Credits::of(null, [], $works));
    }

    public function testAnIdComesOnce(): void
    {
        $group = CreditGroup::standard(StandardGroup::Thanks);
        $work = Attribution::of('a', 'x');

        self::assertInvalid('two groups have the same id', static fn (): Credits => Credits::of(null, [$group, $group]));
        self::assertInvalid('two attributions have the same id', static fn (): Credits => Credits::of(null, [], [$work, $work]));
        self::assertCount(2, Credits::of(null, [], [Attribution::of('1', 'x'), Attribution::of('01', 'x')])->attributions);
    }

    public function testAnEntryIsReplacedInItsPlace(): void
    {
        $credits = Works::full();
        $changed = $credits->withGroup(CreditGroup::standard(StandardGroup::Playtesting))->withAttribution(Attribution::of('map', 'Another map'));

        self::assertSame(['writing', 'playtesting', 'guild'], array_column($changed->groups, 'id'));
        self::assertSame([], $changed->group('playtesting')->credits);
        self::assertSame(['cover', 'map', 'font', 'poem'], array_column($changed->attributions, 'id'));
        self::assertSame('Another map', $changed->attribution('map')->mention);
        self::assertSame('Map by Zoé Carte.', $credits->attribution('map')->mention);

        $longer = $changed->withGroup(CreditGroup::standard(StandardGroup::Thanks))->withAttribution(Attribution::of('last', 'x'));
        self::assertSame(['writing', 'playtesting', 'guild', 'thanks'], array_column($longer->groups, 'id'));
        self::assertSame(['cover', 'map', 'font', 'poem', 'last'], array_column($longer->attributions, 'id'));
    }

    public function testAnEntryIsRemoved(): void
    {
        $credits = Works::full()->withoutGroup('writing')->withoutAttribution('cover');

        self::assertSame(['playtesting', 'guild'], array_column($credits->groups, 'id'));
        self::assertSame([0, 1], array_keys($credits->groups));
        self::assertSame(['map', 'font', 'poem'], array_column($credits->attributions, 'id'));
        self::assertSame([0, 1, 2], array_keys($credits->attributions));
    }

    public function testAnUnknownEntryIsNamed(): void
    {
        $credits = Works::full();

        foreach ([
            [static fn (): Credits => $credits->withoutGroup('nothing'), 'group'],
            [static fn (): CreditGroup => $credits->group('nothing'), 'group'],
            [static fn (): Credits => $credits->withoutAttribution('nothing'), 'attribution'],
            [static fn (): Attribution => $credits->attribution('nothing'), 'attribution'],
        ] as [$call, $kind]) {
            try {
                $call();
                self::fail('An unknown id was accepted.');
            } catch (UnknownEntry $unknownEntry) {
                self::assertSame([$kind, 'nothing', 'The credits have no '.$kind.' "nothing".'], [$unknownEntry->kind, $unknownEntry->id, $unknownEntry->getMessage()]);
            }
        }
    }

    public function testTheGroupsAreOrdered(): void
    {
        $credits = Works::full();

        self::assertSame(['guild', 'writing', 'playtesting'], array_column($credits->withGroupOrder(['guild', 'writing', 'playtesting'])->groups, 'id'));
        self::assertInvalid('the order does not name every group once', static fn (): Credits => $credits->withGroupOrder(['guild', 'writing']));
        self::assertInvalid('two groups have the same id', static fn (): Credits => $credits->withGroupOrder(['guild', 'writing', 'writing']));

        $this->expectException(UnknownEntry::class);
        $credits->withGroupOrder(['guild', 'writing', 'nothing']);
    }

    public function testEachChangeKeepsTheRest(): void
    {
        $full = Works::full();
        $rights = Rights::publicDomain();

        self::assertTrue(Credits::of()->rights->isToConfirm());
        self::assertEquals([$rights, $full->groups, $full->attributions, $full->disclosure], array_values(get_object_vars($full->withRights($rights))));
        self::assertEquals([$full->rights, $full->groups, $full->attributions, null], array_values(get_object_vars($full->withDisclosure(null))));

        $disclosure = CreationDisclosure::of();
        self::assertSame($disclosure, $full->withDisclosure($disclosure)->disclosure);

        foreach ([
            $full->withGroup($full->groups[0]),
            $full->withGroupOrder(['writing', 'playtesting', 'guild']),
            $full->withAttribution($full->attributions[0]),
            $full->withoutContributor(Contributor::person('Nobody')),
        ] as $same) {
            self::assertEquals($full, $same);
        }

        self::assertSame($full->disclosure, $full->withoutGroup('guild')->disclosure);
        self::assertSame($full->disclosure, $full->withoutAttribution('map')->disclosure);
        self::assertSame($full->rights, $full->withoutAttribution('map')->rights);
    }

    public function testTheWorksWhoseTermsNobodyChecked(): void
    {
        $credits = Works::full()->withAttribution(Attribution::of('poem', 'A poem'));
        self::assertSame(['cover', 'poem'], array_column($credits->attributionsToConfirm(), 'id'));
        self::assertSame([0, 1], array_keys($credits->attributionsToConfirm()));

        $confirmed = $credits->withAttribution($credits->attribution('cover')->withRights(Rights::publicDomain()));
        self::assertSame(['poem'], array_column($confirmed->attributionsToConfirm(), 'id'));
        self::assertSame('Photo: Zoé / Nord', $confirmed->attribution('cover')->mention);
    }

    public function testAContributorIsNamedOnceWithAllTheirRoles(): void
    {
        $tester = LocalizedText::of(['en' => 'Tester', 'fr' => 'Tests']);
        $same = LocalizedText::of(['fr' => 'Tests', 'en' => 'Tester']);
        $credits = Credits::of(null, [
            CreditGroup::standard(StandardGroup::Writing, [
                Works::by('123', Relator::Author, Role::named($tester)),
                Works::by('Kim'),
                Works::by('Léo', Relator::Editor),
            ]),
            CreditGroup::standard(StandardGroup::Illustration, [
                Works::by(Contributor::person('123', '123, sorted', 'https://a.example/'), Relator::Illustrator, Relator::Author, Role::named($same)),
                Works::by(Contributor::organization('Léo'), Relator::Publisher),
            ]),
        ]);

        $contributors = $credits->contributors();
        self::assertSame(['123', 'Léo', 'Léo'], array_map(static fn (CreditedContributor $one): string => $one->contributor->name, $contributors));
        self::assertSame(['Author', 'Tester', 'Illustrator'], array_map(static fn (Role $role): string => $role->text(Terms::english()), $contributors[0]->roles));
        self::assertSame([0, 1, 2], array_keys($contributors[0]->roles));
        self::assertSame(['123, sorted', 'https://a.example/'], [$contributors[0]->contributor->sortName, $contributors[0]->contributor->url]);
        self::assertSame([ContributorKind::Person, ContributorKind::Organization], [$contributors[1]->contributor->kind, $contributors[2]->contributor->kind]);
        self::assertTrue($contributors[0]->hasOneOf([Relator::Editor, Relator::Illustrator]));
        self::assertFalse($contributors[0]->hasOneOf([Relator::Editor]));
    }

    public function testSeveralRolesAreAddedToAKnownContributor(): void
    {
        $contributors = Works::with(Works::by('Ann', Relator::Author), Works::by('Ann', Relator::Editor, Relator::Translator))->contributors();

        self::assertCount(1, $contributors);
        self::assertCount(3, $contributors[0]->roles);
    }

    public function testAContributorOfAKindGiven(): void
    {
        self::assertEquals(Contributor::organization('Studio', 'S', 'https://a.example/'), Contributor::of(ContributorKind::Organization, 'Studio', 'S', 'https://a.example/'));
    }

    public function testWhatIsKnownOfAContributorIsNotReplaced(): void
    {
        $first = Contributor::person('Ann', 'First', 'https://a.example/');

        self::assertEquals($first, $first->completedBy(Contributor::person('Ann', 'Second', 'https://b.example/')));
    }

    public function testNamesakesHaveTwoPages(): void
    {
        $first = Contributor::person('Ann', url: 'https://a.example/');
        $second = Contributor::person('Ann', url: 'https://b.example/');
        $credits = Works::with(Works::by($first, Relator::Author), Works::by($second, Relator::Editor), Works::by($second, Relator::Illustrator));

        self::assertCount(2, $credits->contributors());
        self::assertCount(2, $credits->contributors()[1]->roles);
        self::assertFalse($first->isSameAs($second));
        self::assertTrue($first->isSameAs(Contributor::person('Ann')));
        self::assertTrue(Contributor::person('Ann')->isSameAs($first));
    }

    public function testANameWithoutAPageIsTheFirstOfTheName(): void
    {
        $first = Contributor::person('Ann', url: 'https://a.example/');
        $second = Contributor::person('Ann', url: 'https://b.example/');
        $roles = static fn (Credits $credits): array => array_map(static fn (CreditedContributor $one): array => [$one->contributor->url, array_map(static fn (Role $role): ?Relator => $role->relator, $one->roles)], $credits->contributors());

        self::assertSame(
            [['https://a.example/', [Relator::Author, Relator::Illustrator]], ['https://b.example/', [Relator::Editor, Relator::Translator]]],
            $roles(Works::with(Works::by($first, Relator::Author), Works::by($second, Relator::Editor), Works::by('Ann', Relator::Illustrator), Works::by($second, Relator::Translator))),
        );
        self::assertSame(
            [['https://a.example/', [Relator::Author, Relator::Illustrator, Relator::Narrator]], ['https://b.example/', [Relator::Editor]]],
            $roles(Works::with(Works::by('Ann', Relator::Author), Works::by($first, Relator::Illustrator), Works::by($second, Relator::Editor), Works::by($first, Relator::Narrator))),
        );
    }

    public function testAnAccentWrittenInTwoWaysIsOnePerson(): void
    {
        $credits = Works::with(Works::by('Léo', Relator::Author), Works::by("Le\u{0301}o", Relator::Illustrator));

        self::assertCount(1, $credits->contributors());
        self::assertSame([], $credits->withoutContributor(Contributor::person("Le\u{0301}o"))->groups[0]->credits);
    }

    public function testAContributorIsRemovedFromEveryGroup(): void
    {
        $page = Contributor::person('Ann', url: 'https://a.example/');
        $namesake = Contributor::person('Ann', url: 'https://b.example/');
        $studio = Contributor::organization('Ann');
        $credits = Credits::of(Rights::reserved('Ann'), [
            CreditGroup::standard(StandardGroup::Writing, [Works::by('Ann', Relator::Author), Works::by($namesake, Relator::Editor), Works::by('Léo')]),
            CreditGroup::of('quiet', StandardGroup::Thanks, [Works::by($page), Works::by($studio)], false),
            CreditGroup::standard(StandardGroup::Support, [Works::by($page)]),
        ]);

        $spared = $credits->withoutContributor($page);
        self::assertSame([['Ann', 'Léo'], ['Ann'], []], array_map($this->names(...), $spared->groups));
        self::assertSame($namesake, $spared->groups[0]->credits[0]->contributor);
        self::assertSame($studio, $spared->groups[1]->credits[0]->contributor);
        self::assertFalse($spared->groups[1]->showRoles);
        self::assertSame('Ann', $spared->rights->holder);

        self::assertSame([['Léo'], ['Ann'], []], array_map($this->names(...), $credits->withoutContributor(Contributor::person('Ann'))->groups));
    }

    /**
     * @return list<string>
     */
    private function names(CreditGroup $group): array
    {
        $names = [];

        foreach ($group->credits as $index => $credit) {
            self::assertCount($index, $names);
            $names[] = $credit->contributor->name;
        }

        return $names;
    }
}
