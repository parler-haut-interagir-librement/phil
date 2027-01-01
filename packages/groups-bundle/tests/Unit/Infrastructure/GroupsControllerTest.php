<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use LogicException;
use Override;
use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Application\CreationRefusal;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Infrastructure\Http\FormError;
use Phil\GroupsBundle\Infrastructure\Http\GroupForm;
use Phil\GroupsBundle\Infrastructure\Http\GroupsController;
use Phil\GroupsBundle\Infrastructure\Policy\TrustLevelCreationPolicy;
use Phil\GroupsBundle\PhilGroupsBundle;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\FixedCsrf;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader as RoutesLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(GroupsController::class)]
#[CoversClass(GroupForm::class)]
#[CoversClass(CreationRefusal::class)]
#[CoversClass(TrustLevelCreationPolicy::class)]
#[CoversClass(FormError::class)]
final class GroupsControllerTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World(new class implements GroupCreationPolicyInterface {
            #[Override]
            public function refusal(string $member): ?string
            {
                return 'eve' === $member ? 'Creating a group opens at the trust level "member".' : null;
            }
        });
    }

    public function testTheDirectoryListsTheListedGroupsAndOffersToCreateOne(): void
    {
        $this->group('chess', Visibility::Public);
        $this->group('quiet', Visibility::Private);
        $this->group('hidden', Visibility::Unlisted);
        $this->group('secret', Visibility::Secret);

        $response = $this->controller()->directory(Request::create('/groups/'));
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('<a href="/groups/chess">Chess</a>', $html);
        self::assertStringContainsString('<a href="/groups/quiet">Quiet</a>', $html);
        self::assertStringNotContainsString('hidden', $html);
        self::assertStringNotContainsString('secret', $html);
        self::assertStringContainsString('<a href="/groups/new">Create a group</a>', $html);
        self::assertStringNotContainsString('<nav', $html);
    }

    public function testTheDirectoryIsReadByPages(): void
    {
        foreach (range(1, GroupsController::PER_PAGE + 1) as $number) {
            $this->group(\sprintf('group-%03d', $number), Visibility::Public);
        }

        $first = (string) $this->controller()->directory(Request::create('/groups/?page=0'))->getContent();
        $second = (string) $this->controller()->directory(Request::create('/groups/?page=2'))->getContent();
        $far = (string) $this->controller()->directory(Request::create('/groups/?page=999999'))->getContent();

        self::assertSame(GroupsController::PER_PAGE, substr_count($first, '<li>'));
        self::assertStringContainsString('group-050', $first);
        self::assertStringNotContainsString('group-051', $first);
        self::assertStringContainsString('<a href="/groups/?page=2" rel="next">', $first);
        self::assertStringNotContainsString('rel="prev"', $first);
        self::assertSame(1, substr_count($second, '<li>'));
        self::assertStringContainsString('group-051', $second);
        self::assertStringContainsString('<a href="/groups/?page=1" rel="prev">', $second);
        self::assertStringNotContainsString('rel="next"', $second);
        self::assertStringContainsString('<a href="/groups/?page=9999" rel="prev">', $far, 'A page beyond the last read is the highest one.');
    }

    public function testAFullPageWithoutMoreHasNoNextPage(): void
    {
        foreach (range(1, GroupsController::PER_PAGE) as $number) {
            $this->group(\sprintf('group-%03d', $number), Visibility::Public);
        }

        $html = (string) $this->controller()->directory(Request::create('/groups/'))->getContent();

        self::assertSame(GroupsController::PER_PAGE, substr_count($html, '<li>'));
        self::assertStringNotContainsString('<nav', $html);
    }

    public function testAVisitorReadsThePageAndIsAskedToSignInToJoin(): void
    {
        $this->group('chess', Visibility::Public);
        $this->world->groups->join($this->id('chess'), 'ada');

        $response = $this->controller()->group('chess');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('<h1>Chess</h1>', $html);
        self::assertStringContainsString('Sign in to join this group.', $html);
        self::assertMatchesRegularExpression('/<li>\s+ada\s+<\/li>/', $html);
        self::assertStringNotContainsString('<form', $html);
    }

    public function testASecretOrUnknownGroupIsNotFound(): void
    {
        $this->group('secret', Visibility::Secret);

        self::assertThrown(NotFoundHttpException::class, 'There is no group "secret".', fn (): Response => $this->controller('ada')->group('secret'));
        self::assertThrown(NotFoundHttpException::class, 'There is no group "nowhere".', fn (): Response => $this->controller()->group('nowhere'));
        self::assertThrown(NotFoundHttpException::class, 'There is no group "Not A Slug".', fn (): Response => $this->controller()->group('Not A Slug'));
        self::assertSame(Response::HTTP_OK, $this->controller('bob')->group('secret')->getStatusCode(), 'Its organizer finds it.');
    }

    public function testAMemberJoinsAnOpenGroupWithTheFormsToken(): void
    {
        $this->group('chess', Visibility::Public);
        $id = $this->id('chess');

        $html = (string) $this->controller('ada')->group('chess')->getContent();
        self::assertStringContainsString('<form method="post" action="/groups/chess/join">', $html);
        self::assertStringContainsString('value="valid-phil_groups_join_'.$id.'"', $html);
        self::assertStringContainsString('<button>Join</button>', $html);
        self::assertStringNotContainsString('Leave the group', $html);

        self::assertThrown(AccessDeniedHttpException::class, 'The form has expired', fn (): Response => $this->controller('ada')->join($this->post([]), 'chess'));
        self::assertNull($this->world->groups->roleOf($id, 'ada'));

        $response = $this->controller('ada')->join($this->post(['_token' => 'valid-phil_groups_join_'.$id]), 'chess');

        $this->assertRedirectsTo('/groups/chess', $response);
        self::assertSame(GroupRole::Member, $this->world->groups->roleOf($id, 'ada'));
        $member = (string) $this->controller('ada')->group('chess')->getContent();
        self::assertStringContainsString('<button>Leave the group</button>', $member);
        self::assertStringContainsString('value="valid-phil_groups_leave_'.$id.'"', $member);
    }

    public function testTheFormsNeedASignedInMember(): void
    {
        $this->group('chess', Visibility::Public);

        $controller = $this->controller();

        foreach ([$controller->join(...), $controller->leave(...), $controller->approve(...), $controller->edit(...)] as $action) {
            self::assertThrown(AccessDeniedException::class, 'Sign in to take part in the groups.', fn (): Response => $action($this->post([]), 'chess'));
        }

        self::assertThrown(AccessDeniedException::class, 'Sign in', fn (): Response => $this->controller()->create(Request::create('/groups/new')));
    }

    public function testAMemberAsksAndAnOrganizerApproves(): void
    {
        $this->group('chess', Visibility::Public, JoinPolicy::Request);
        $id = $this->id('chess');

        self::assertStringContainsString('<button>Ask to join</button>', (string) $this->controller('ada')->group('chess')->getContent());
        $this->controller('ada')->join($this->post(['_token' => 'valid-phil_groups_join_'.$id]), 'chess');
        self::assertStringContainsString('<button>Withdraw my request</button>', (string) $this->controller('ada')->group('chess')->getContent());

        $html = (string) $this->controller('bob')->group('chess')->getContent();
        self::assertStringContainsString('<form method="post" action="/groups/chess/approve">', $html);
        self::assertStringContainsString('value="valid-phil_groups_approve_'.$id.'"', $html);
        self::assertStringContainsString('<input type="hidden" name="member" value="ada">', $html);
        self::assertStringContainsString('<a href="/groups/chess/edit">Change the group</a>', $html);

        self::assertThrown(AccessDeniedHttpException::class, 'expired', fn (): Response => $this->controller('bob')->approve($this->post(['member' => 'ada']), 'chess'));

        $response = $this->controller('bob')->approve($this->post(['_token' => 'valid-phil_groups_approve_'.$id, 'member' => 'ada']), 'chess');

        $this->assertRedirectsTo('/groups/chess', $response);
        self::assertSame(GroupRole::Member, $this->world->groups->roleOf($id, 'ada'));
    }

    #[TestWith(['fr', Privilege::CREATE_GROUP, 'La création d’un groupe s’ouvre au niveau de confiance « member ».'])]
    #[TestWith(['fr', 'unknown', 'Aucun niveau de confiance ne permet de créer un groupe.'])]
    #[TestWith(['en', Privilege::CREATE_GROUP, 'Creating a group opens at the trust level “member”.'])]
    #[TestWith(['en', 'unknown', 'No trust level opens the creation of a group.'])]
    public function testARefusedCreationIsSaidInTheLanguageOfThePage(string $locale, string $privilege, string $reason): void
    {
        $this->world = new World(new TrustLevelCreationPolicy(new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), new MockClock()), $privilege));

        $response = $this->controller('eve', $locale)->create($this->post(['slug' => 'eves', 'name' => 'Eve’s', 'description' => '', 'visibility' => 'public', 'join_policy' => 'open', '_token' => 'valid-phil_groups_form']));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('<p>'.$reason.'</p>', (string) $response->getContent());
    }

    public function testARefusedApprovalSaysItOnce(): void
    {
        $this->group('chess', Visibility::Public, JoinPolicy::Request);
        $id = $this->id('chess');

        $html = (string) $this->controller('ada', 'fr')->approve($this->post(['_token' => 'valid-phil_groups_approve_'.$id, 'member' => 'cy']), 'chess')->getContent();

        self::assertStringContainsString('Seuls les organisateurs et coorganisateurs de ce groupe approuvent les demandes.', $html);
        self::assertStringNotContainsString('Only an organizer', $html);
        self::assertSame(1, substr_count($html, '<p>'), 'Only the way back follows.');
    }

    public function testApprovingNeedsAManagerAndARequest(): void
    {
        $this->group('chess', Visibility::Public, JoinPolicy::Request);
        $id = $this->id('chess');
        $this->world->groups->join($id, 'ada');
        $this->world->groups->approve($id, 'bob', 'ada');
        $this->world->groups->join($id, 'cy');

        $token = ['_token' => 'valid-phil_groups_approve_'.$id];

        $refused = $this->controller('ada')->approve($this->post([...$token, 'member' => 'cy']), 'chess');

        self::assertSame(Response::HTTP_FORBIDDEN, $refused->getStatusCode());
        self::assertSame('no-store, private', $refused->headers->get('Cache-Control'));
        self::assertStringContainsString('<h1>Not allowed</h1>', (string) $refused->getContent());
        self::assertStringContainsString('Only an organizer or a co-organizer of this group approves the requests.', (string) $refused->getContent());
        self::assertStringContainsString('<a href="/groups/">Back to the groups</a>', (string) $refused->getContent());
        self::assertSame(MembershipStatus::Requested, $this->world->groupRepository->membership($id, 'cy')?->status());

        foreach (['dan', ''] as $member) {
            $response = $this->controller('bob')->approve($this->post([...$token, 'member' => $member]), 'chess');

            self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
            self::assertStringContainsString('<p class="error" role="alert">This person has no request waiting in the group.</p>', (string) $response->getContent());
        }

        self::assertThrown(BadRequestException::class, 'non-scalar', fn (): Response => $this->controller('bob')->approve($this->post([...$token, 'member' => ['cy']]), 'chess'));
    }

    public function testJoiningTwiceOrWithoutAnInvitationSaysWhy(): void
    {
        $this->group('chess', Visibility::Public);
        $this->group('club', Visibility::Public, JoinPolicy::Invitation);

        $member = $this->controller('bob')->join($this->post(['_token' => 'valid-phil_groups_join_'.$this->id('chess')]), 'chess');
        $outsider = $this->controller('ada')->join($this->post(['_token' => 'valid-phil_groups_join_'.$this->id('club')]), 'club');

        self::assertSame(Response::HTTP_CONFLICT, $member->getStatusCode());
        self::assertStringContainsString('You are already a member of this group.', (string) $member->getContent());
        self::assertSame(Response::HTTP_CONFLICT, $outsider->getStatusCode());
        self::assertStringContainsString('This group is joined on invitation only: ask one of its organizers to invite you.', (string) $outsider->getContent());
        self::assertStringNotContainsString('<button>Join</button>', (string) $outsider->getContent());
    }

    public function testAnInvitationIsAcceptedOrDeclined(): void
    {
        $this->group('club', Visibility::Private, JoinPolicy::Invitation);
        $id = $this->id('club');
        $this->world->groups->invite($id, 'bob', 'ada');

        $html = (string) $this->controller('ada')->group('club')->getContent();

        self::assertStringContainsString('<button>Accept the invitation</button>', $html);
        self::assertStringContainsString('<button>Decline the invitation</button>', $html);

        $this->assertRedirectsTo('/groups/club', $this->controller('ada')->leave($this->post(['_token' => 'valid-phil_groups_leave_'.$id]), 'club'));
        self::assertNull($this->world->groupRepository->membership($id, 'ada'));
    }

    public function testLeavingSaysWhyWhenRefused(): void
    {
        $this->group('chess', Visibility::Public);
        $id = $this->id('chess');
        $token = ['_token' => 'valid-phil_groups_leave_'.$id];

        self::assertThrown(AccessDeniedHttpException::class, 'expired', fn (): Response => $this->controller('bob')->leave($this->post([]), 'chess'));

        $last = $this->controller('bob')->leave($this->post($token), 'chess');
        $outsider = $this->controller('ada')->leave($this->post($token), 'chess');

        self::assertSame(Response::HTTP_CONFLICT, $last->getStatusCode());
        self::assertStringContainsString('You are the last organizer of this group: make another member an organizer before you leave.', (string) $last->getContent());
        self::assertSame(Response::HTTP_CONFLICT, $outsider->getStatusCode());
        self::assertStringContainsString('You have no membership in this group to leave.', (string) $outsider->getContent());
    }

    public function testAMemberCreatesAGroup(): void
    {
        $form = $this->controller('ada')->create(Request::create('/groups/new'));
        $html = (string) $form->getContent();

        self::assertSame(Response::HTTP_OK, $form->getStatusCode());
        self::assertSame('no-store, private', $form->headers->get('Cache-Control'));
        self::assertStringContainsString('<h1>Create a group</h1>', $html);
        self::assertStringContainsString('<form method="post" action="/groups/new">', $html);
        self::assertStringContainsString('value="valid-phil_groups_form"', $html);
        self::assertStringContainsString('<a href="/groups/">Cancel</a>', $html);
        self::assertStringContainsString('<input type="radio" name="visibility" value="public" checked>', $html);
        self::assertStringNotContainsString('role="alert"', $html);

        $response = $this->controller('ada')->create($this->post(['slug' => 'go-club', 'name' => 'Go club', 'description' => 'Stones.', 'visibility' => 'private', 'join_policy' => 'request', '_token' => 'valid-phil_groups_form']));

        $this->assertRedirectsTo('/groups/go-club', $response);
        $group = $this->world->groupRepository->findBySlug('go-club');
        self::assertInstanceOf(Group::class, $group);
        self::assertSame(['Go club', 'Stones.', Visibility::Private, JoinPolicy::Request], [$group->name(), $group->description(), $group->visibility(), $group->joinPolicy()]);
        self::assertSame(GroupRole::Organizer, $this->world->groups->roleOf($group->id(), 'ada'));
    }

    public function testARefusedFormKeepsWhatWasTypedAndNamesEachRule(): void
    {
        $response = $this->controller('ada')->create($this->post(['slug' => 'Go Club!', 'name' => '', 'description' => "Bell\x07", 'visibility' => 'everyone', 'join_policy' => 'maybe', '_token' => 'valid-phil_groups_form']));
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('The group was not saved: correct the fields below, what you typed is kept.', $html);
        self::assertStringContainsString('value="Go Club!"', $html);
        self::assertStringContainsString('aria-describedby="slug-help slug-error" aria-invalid="true"', $html);
        self::assertStringContainsString('<p class="error" id="slug-error">The address is 1 to 64 lowercase letters, digits or hyphens, and neither starts nor ends with a hyphen.</p>', $html);
        self::assertStringContainsString('<input id="name" name="name" value="" required maxlength="120" aria-invalid="true" aria-describedby="name-error">', $html);
        self::assertStringContainsString('<p class="error" id="name-error">The name is 1 to 120 characters on one line.</p>', $html);
        self::assertStringContainsString('<p class="error" id="description-error">The description is at most 10,000 bytes, without control characters but line breaks and tabs.</p>', $html);
        self::assertStringContainsString('<p class="error" id="visibility-error">Choose who sees the group.</p>', $html);
        self::assertStringContainsString('<p class="error" id="join_policy-error">Choose how people join the group.</p>', $html);
        self::assertSame([], $this->world->groupRepository->listed(10, 0));
    }

    public function testATakenOrReservedSlugOrAnExpiredFormKeepsTheInput(): void
    {
        $this->group('chess', Visibility::Public);
        $fields = ['name' => 'Chess again', 'description' => 'Rooks.', 'visibility' => 'public', 'join_policy' => 'open'];

        $taken = $this->controller('ada')->create($this->post([...$fields, 'slug' => 'chess', '_token' => 'valid-phil_groups_form']));
        $reserved = $this->controller('ada')->create($this->post([...$fields, 'slug' => 'new', '_token' => 'valid-phil_groups_form']));
        $expired = $this->controller('ada')->create($this->post([...$fields, 'slug' => 'rooks', '_token' => 'stale']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $taken->getStatusCode());
        self::assertStringContainsString('Another group already uses this address: choose another one.', (string) $taken->getContent());
        self::assertStringContainsString('value="Chess again"', (string) $taken->getContent());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $reserved->getStatusCode());
        self::assertStringContainsString('The address “new” is kept for the pages of the groups: choose another one.', (string) $reserved->getContent());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $expired->getStatusCode());
        self::assertStringContainsString('<p class="error" id="_form-error">The form has expired: send it again, what you typed is kept.</p>', (string) $expired->getContent());
        self::assertStringContainsString('value="rooks"', (string) $expired->getContent());

        $both = (string) $this->controller('ada')->create($this->post([...$fields, 'slug' => 'Rooks', '_token' => 'stale']))->getContent();
        self::assertStringContainsString('id="_form-error"', $both, 'An expired form names the rules its fields break too.');
        self::assertStringContainsString('id="slug-error"', $both);
        self::assertNotInstanceOf(Group::class, $this->world->groupRepository->findBySlug('rooks'));
    }

    public function testARefusedPermissionHasItsOwnPage(): void
    {
        $response = $this->controller('eve')->create($this->post(['slug' => 'eves', 'name' => 'Eve’s', 'description' => '', 'visibility' => 'public', 'join_policy' => 'open', '_token' => 'valid-phil_groups_form']));
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('<title>Not allowed</title>', $html);
        self::assertStringContainsString('<p class="notice">Your account cannot create a group yet, for the reason below: keep taking part in the community, or ask an administrator.</p>', $html);
        self::assertStringContainsString('<p>Creating a group opens at the trust level &quot;member&quot;.</p>', $html);
        self::assertSame(2, substr_count($html, '<p>'));
        self::assertStringNotContainsString('<form', $html);
    }

    public function testOnlyAnOrganizerRevisesTheGroup(): void
    {
        $this->group('chess', Visibility::Public);
        $this->group('go', Visibility::Public);
        $id = $this->id('chess');
        $this->world->groups->join($id, 'ada');

        $refused = $this->controller('ada')->edit(Request::create('/groups/chess/edit'), 'chess');
        self::assertSame(Response::HTTP_FORBIDDEN, $refused->getStatusCode());
        self::assertStringContainsString('Only an organizer of this group changes it: ask one of its organizers.', (string) $refused->getContent());
        self::assertSame(1, substr_count((string) $refused->getContent(), '<p>'), 'No reason follows when none was given: only the way back.');
        self::assertStringNotContainsString('Change the group', (string) $this->controller('ada')->group('chess')->getContent());

        $form = (string) $this->controller('bob')->edit(Request::create('/groups/chess/edit'), 'chess')->getContent();
        self::assertStringContainsString('<h1>Change the group</h1>', $form);
        self::assertStringContainsString('<form method="post" action="/groups/chess/edit">', $form);
        self::assertStringContainsString('<a href="/groups/chess">Cancel</a>', $form);
        self::assertStringContainsString('value="Chess"', $form);
        self::assertStringContainsString('<button>Save the changes</button>', $form);

        $fields = ['name' => 'Chess club', 'description' => '', 'visibility' => 'private', 'join_policy' => 'open', '_token' => 'valid-phil_groups_form'];
        $invalid = $this->controller('bob')->edit($this->post([...$fields, 'slug' => '-chess']), 'chess');
        $taken = $this->controller('bob')->edit($this->post([...$fields, 'slug' => 'go']), 'chess');
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $invalid->getStatusCode());
        self::assertStringContainsString('value="-chess"', (string) $invalid->getContent());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $taken->getStatusCode());
        self::assertStringContainsString('Another group already uses this address', (string) $taken->getContent());

        $this->assertRedirectsTo('/groups/chess-club', $this->controller('bob')->edit($this->post([...$fields, 'slug' => 'chess-club']), 'chess'));
        self::assertSame('Chess club', $this->world->groupRepository->findBySlug('chess-club')?->name());
    }

    public function testThePagesSpeakFrench(): void
    {
        $refused = (string) $this->controller('ada', 'fr')->create($this->post(['slug' => 'A', 'name' => 'x', '_token' => 'valid-phil_groups_form']))->getContent();

        self::assertStringContainsString('L’adresse compte de 1 à 64 lettres minuscules', $refused);
        self::assertStringContainsString('Choisissez qui voit le groupe.', $refused);
    }

    public function testAnEmailAddressIsNotAMember(): void
    {
        $this->group('chess', Visibility::Public);

        self::assertThrown(LogicException::class, 'stable member identifier', fn (): Response => $this->controller('ada@example.com')->group('chess'));
    }

    public function testAnotherLayoutIsExtended(): void
    {
        $html = (string) $this->controller(layout: '@PhilGroups/bare.html.twig')->directory(Request::create('/groups/'))->getContent();

        self::assertStringStartsWith('<bare>', $html);
    }

    private function group(string $slug, Visibility $visibility, JoinPolicy $joinPolicy = JoinPolicy::Open): void
    {
        $this->world->groups->create('bob', $slug, ucfirst($slug), '', $visibility, $joinPolicy);
    }

    private function id(string $slug): string
    {
        return $this->world->groupRepository->findBySlug($slug)?->id() ?? '';
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields): Request
    {
        return Request::create('/groups/', 'POST', $fields);
    }

    private function assertRedirectsTo(string $url, Response $response): void
    {
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame($url, $response->headers->get('Location'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    private function controller(?string $member = null, string $locale = 'en', string $layout = PhilGroupsBundle::DEFAULT_LAYOUT): GroupsController
    {
        $root = \dirname(__DIR__, 3);
        $routes = new RoutesLoader(new FileLocator($root.'/config'))->load('routes.php');
        $routes->addPrefix('/groups');
        // The tabs of the modules the world registers, whose routes the application declares.
        $routes->add('group_meetings', new Route('/groups/{slug}/meetings'));
        $routes->add('group_forum', new Route('/groups/{slug}/forum'));

        $urls = new UrlGenerator($routes, new RequestContext());

        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilGroups');
        $loader->addPath(__DIR__.'/templates', 'PhilGroups');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_groups+intl-icu.'.$language.'.php', $language, 'phil_groups+intl-icu');
        }

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension($urls));

        $tokens = new TokenStorage();

        if (null !== $member) {
            $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($member, null), 'main'));
        }

        return new GroupsController($this->world->groups, $this->world->pages, $twig, $tokens, new FixedCsrf(), $urls, $layout);
    }
}
