<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GroupsBundle\Application\GroupPage;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\Spaces\SpaceTab;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The templates the application renders from its own controllers, with strict variables so that a variable left out
 * that the template needs fails here rather than on a page.
 */
#[CoversNothing]
final class TemplatesTest extends TestCase
{
    private const string GROUP = '01JKG00000000000000000000A';

    public function testAMemberSeesTheContentTheModulesTheMembersAndTheirRoles(): void
    {
        $group = $this->group(Visibility::Private, JoinPolicy::Request);
        $page = new GroupPage($group, $this->membership('ada', GroupRole::Member), true, [new SpaceTab('forum', 'space_forum', 'Forum')], 2);

        $html = $this->render('group', [
            'page' => $page,
            'members' => [$this->membership('bob', GroupRole::Organizer), $this->membership('ada', GroupRole::Member)],
            'names' => ['bob' => 'Bob <Builder>'],
        ]);

        self::assertStringContainsString('<title>Chess &amp; Tea</title>', $html);
        self::assertStringContainsString('Private · On request · 2 members', $html);
        self::assertStringContainsString('<p class="notice">Member</p>', $html);
        self::assertStringContainsString('<p>Thursdays at the library.</p>', $html);
        self::assertStringContainsString('<a href="/space_forum?slug=chess-tea">Forum</a>', $html);
        self::assertMatchesRegularExpression('/Bob &lt;Builder&gt;\s+\(Organizer\)/', $html);
        self::assertMatchesRegularExpression('/<li>\s+ada\s+<\/li>/', $html, 'A member without a name shows by identifier, and no role.');
        self::assertStringNotContainsString('requests', strtolower($html));
    }

    public function testTheModuleTabsTakeTheRouteParametersOfTheApplication(): void
    {
        $page = new GroupPage($this->group(Visibility::Public, JoinPolicy::Open), null, true, [new SpaceTab('forum', 'space_forum', 'Forum')], 0);

        $html = $this->render('group', ['page' => $page, 'tab_parameters' => ['space' => self::GROUP]]);

        self::assertStringContainsString('<a href="/space_forum?space='.self::GROUP.'">Forum</a>', $html);
        self::assertStringContainsString('no member', $html);
        self::assertStringNotContainsString('class="notice"', $html);
    }

    public function testAnOutsiderOfAPrivateGroupSeesItsCardButNotItsContent(): void
    {
        $page = new GroupPage($this->group(Visibility::Private, JoinPolicy::Invitation), null, false, [], 5);

        $html = $this->render('group', ['page' => $page], 'fr');

        self::assertStringContainsString('Privé · Sur invitation · 5 membres', $html);
        self::assertStringContainsString('Seuls les membres voient le contenu de ce groupe.', $html);
        self::assertStringNotContainsString('Thursdays', $html);
    }

    public function testAPendingMembershipShowsItsStatus(): void
    {
        $requested = new GroupPage($this->group(Visibility::Public, JoinPolicy::Request), $this->membership('ada', GroupRole::Member, MembershipStatus::Requested), true, [], 1);

        self::assertStringContainsString('<p class="notice">Your request waits for an organizer.</p>', $this->render('group', ['page' => $requested]));
    }

    public function testOnlyWhoeverManagesTheMembersSeesTheRequests(): void
    {
        $requests = [$this->membership('cy', GroupRole::Member, MembershipStatus::Requested)];
        $group = $this->group(Visibility::Public, JoinPolicy::Request);

        $organizer = $this->render('group', ['page' => new GroupPage($group, $this->membership('bob', GroupRole::CoOrganizer), true, [], 1), 'requests' => $requests]);
        $member = $this->render('group', ['page' => new GroupPage($group, $this->membership('ada', GroupRole::Member), true, [], 1), 'requests' => $requests]);

        self::assertStringContainsString('<p class="notice">Co-organizer</p>', $organizer);
        self::assertStringContainsString('<h2>1 request</h2>', $organizer);
        self::assertMatchesRegularExpression('/cy,\s+<time datetime="2026-12-01">2026-12-01<\/time>/', $organizer);
        self::assertStringNotContainsString('<h2>', $member);
    }

    public function testTheDirectoryLinksEachGroupAndItsPages(): void
    {
        $html = $this->render('directory', [
            'groups' => [$this->group(Visibility::Public, JoinPolicy::Open)],
            'group_route' => 'club',
            'previous_url' => '/groups?page=1',
            'next_url' => '/groups?page=3',
        ]);

        self::assertMatchesRegularExpression('/<a href="\/club\?slug=chess-tea">Chess &amp; Tea<\/a>\s+· Public\s+· Open to all/', $html);
        self::assertStringContainsString('<a href="/groups?page=1" rel="prev">Previous</a>', $html);
        self::assertStringContainsString('<a href="/groups?page=3" rel="next">Next</a>', $html);
    }

    public function testAnEmptyDirectorySaysSoUnderTheDefaultRouteWithoutPages(): void
    {
        $html = $this->render('directory', ['groups' => [], 'previous_url' => null, 'next_url' => null], 'fr');

        self::assertStringContainsString('Aucun groupe n’est encore listé.', $html);
        self::assertStringNotContainsString('<nav', $html);
        self::assertStringContainsString('/phil_groups_group?slug=chess-tea', $this->render('directory', ['groups' => [$this->group(Visibility::Public, JoinPolicy::Open)]]));
    }

    public function testBothLanguagesNameEveryCaseTheTemplatesTranslate(): void
    {
        $catalogues = [];

        foreach (['en', 'fr'] as $locale) {
            $catalogue = require \dirname(__DIR__, 3).'/translations/phil_groups+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalogue);
            $catalogues[$locale] = $catalogue;
        }

        self::assertSame(array_keys($catalogues['en']), array_keys($catalogues['fr']));

        foreach ([...array_map(static fn (Visibility $case): string => 'visibility.'.$case->value, Visibility::cases()), ...array_map(static fn (JoinPolicy $case): string => 'join_policy.'.$case->value, JoinPolicy::cases()), ...array_map(static fn (GroupRole $case): string => 'role.'.$case->value, GroupRole::cases()), ...array_map(static fn (MembershipStatus $case): string => 'status.'.$case->value, MembershipStatus::cases())] as $key) {
            self::assertArrayHasKey($key, $catalogues['en']);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en'): string
    {
        $root = \dirname(__DIR__, 3);
        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilGroups');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_groups+intl-icu.'.$language.'.php', $language, 'phil_groups+intl-icu');
        }

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/'.$route.([] === $parameters ? '' : '?'.http_build_query($parameters))));

        return $twig->render('@PhilGroups/'.$template.'.html.twig', $context);
    }

    private function group(Visibility $visibility, JoinPolicy $joinPolicy): Group
    {
        return new Group(self::GROUP, 'chess-tea', 'Chess & Tea', 'Thursdays at the library.', $visibility, $joinPolicy, 'bob', new DateTimeImmutable('2026-11-01'));
    }

    private function membership(string $member, GroupRole $role, MembershipStatus $status = MembershipStatus::Active): Membership
    {
        return new Membership(self::GROUP, $member, $role, $status, new DateTimeImmutable('2026-12-01'));
    }
}
