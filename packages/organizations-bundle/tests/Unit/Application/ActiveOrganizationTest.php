<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Unit\Application;

use Phil\OrganizationsBundle\Application\ActiveChoice;
use Phil\OrganizationsBundle\Application\ActiveContext;
use Phil\OrganizationsBundle\Application\ActiveOrganization;
use Phil\OrganizationsBundle\Application\Exception\NotAMember;
use Phil\OrganizationsBundle\Application\Exception\PermissionDenied;
use Phil\OrganizationsBundle\Application\Exception\UnknownOrganization;
use Phil\OrganizationsBundle\Application\OrganizationAccess;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\OrganizationsBundle\Infrastructure\Session\SessionActiveChoice;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversClass(ActiveOrganization::class)]
#[CoversClass(ActiveContext::class)]
#[CoversClass(ActiveChoice::class)]
#[CoversClass(OrganizationAccess::class)]
#[CoversClass(SessionActiveChoice::class)]
#[CoversClass(PermissionDenied::class)]
final class ActiveOrganizationTest extends TestCase
{
    private Stage $stage;

    private Organization $acme;

    private Session $session;

    private Request $request;

    private ActiveOrganization $active;

    protected function setUp(): void
    {
        $this->stage = new Stage();
        $this->acme = $this->stage->acme();
        $this->session = new Session(new MockArraySessionStorage());
        $this->request = new Request();
        $this->request->setSession($this->session);

        $requests = new RequestStack([$this->request]);
        $this->active = new ActiveOrganization($this->stage->store, $this->stage->access, new SessionActiveChoice($requests));
    }

    public function testAMemberActsInTheOrganizationTheyChose(): void
    {
        $bob = Stage::member('bob');
        self::assertNull($this->active->current($bob));

        $current = $this->active->choose($this->acme->id, $bob);

        self::assertEquals($current, $this->active->current($bob));
        self::assertSame($this->acme->id->value, $current->organization->id->value);
        self::assertNull($current->role);
        self::assertSame(['admin'], $current->roles);
        self::assertTrue($current->hasRole('admin'));
        self::assertFalse($current->hasRole('member'));
        self::assertTrue($current->can('members.manage'));
        self::assertFalse($current->can('no.such'));

        $this->active->clear();
        self::assertNull($this->active->current($bob));
    }

    public function testAChosenRoleLimitsThePermissions(): void
    {
        $bob = Stage::member('bob');
        $this->stage->members->changeRoles($this->acme->id, Stage::member('ann'), $bob, ['admin', 'billing']);

        $context = $this->active->choose($this->acme->id, $bob, 'billing');

        self::assertEquals($context, $this->active->current($bob));
        self::assertSame('billing', $context->role);
        self::assertSame(['billing'], $context->roles);
        self::assertTrue($context->can('billing.read'));
        self::assertFalse($context->can('members.manage'));
        self::assertSame($context->permissions, $this->stage->access->permissions($this->acme->id, $bob, 'billing'));
        self::assertSame([], $this->stage->access->permissions($this->acme->id, $bob, 'owner'));
    }

    public function testTheRightsFollowTheMembership(): void
    {
        $bob = Stage::member('bob');
        $this->active->choose($this->acme->id, $bob);
        $this->stage->members->changeRoles($this->acme->id, Stage::member('ann'), $bob, ['member']);

        self::assertSame(['member'], $this->active->current($bob)?->roles);
        self::assertFalse($this->active->current($bob)->can('members.manage'));

        $this->stage->members->changeRoles($this->acme->id, Stage::member('ann'), $bob, ['admin']);
        $this->stage->organizations->archive($this->acme->id, Stage::member('ann'));
        self::assertTrue($this->active->current($bob)?->can('organization.view'));
        self::assertFalse($this->active->current($bob)->can('members.manage'));
    }

    public function testTheChoiceIsForgottenOnceTheMemberLeft(): void
    {
        $bob = Stage::member('bob');
        $this->active->choose($this->acme->id, $bob);
        $this->stage->members->leave($this->acme->id, $bob);

        self::assertNull($this->active->current($bob));
        self::assertFalse($this->session->has(SessionActiveChoice::KEY));

        $this->stage->members->add($this->acme->id, Stage::member('ann'), $bob, ['admin']);
        self::assertNull($this->active->current($bob), 'Coming back does not bring the old choice back.');
    }

    public function testTheChoiceIsForgottenOnceTheRoleIsLost(): void
    {
        $bob = Stage::member('bob');
        $this->active->choose($this->acme->id, $bob, 'admin');
        $this->stage->members->changeRoles($this->acme->id, Stage::member('ann'), $bob, ['member']);

        self::assertNull($this->active->current($bob));
        self::assertFalse($this->session->has(SessionActiveChoice::KEY));
    }

    public function testAnotherMemberDoesNotInheritTheChoice(): void
    {
        $this->active->choose($this->acme->id, Stage::member('ann'));

        self::assertNull($this->active->current(Stage::member('bob')));
        self::assertFalse($this->session->has(SessionActiveChoice::KEY));
    }

    public function testAnOrganizationThatIsGoneIsForgotten(): void
    {
        $this->session->set(SessionActiveChoice::KEY, ['member' => 'ann', 'organization' => 'gone', 'role' => null]);

        self::assertNull($this->active->current(Stage::member('ann')));
        self::assertFalse($this->session->has(SessionActiveChoice::KEY));
    }

    public function testARefusedChoiceKeepsThePreviousOne(): void
    {
        $bob = Stage::member('bob');
        $this->active->choose($this->acme->id, $bob);

        foreach ([
            NotAMember::class => fn (): ActiveContext => $this->active->choose($this->acme->id, Stage::member('eve')),
            PermissionDenied::class => fn (): ActiveContext => $this->active->choose($this->acme->id, $bob, 'owner'),
            UnknownOrganization::class => fn (): ActiveContext => $this->active->choose(OrganizationId::fromString('gone'), $bob),
        ] as $expected => $choose) {
            try {
                $choose();
                self::fail('The choice was taken.');
            } catch (NotAMember|PermissionDenied|UnknownOrganization $refused) {
                self::assertInstanceOf($expected, $refused);
            }
        }

        self::assertNotNull($this->active->current($bob));
    }

    #[DataProvider('provideBrokenChoices')]
    public function testABrokenSessionValueIsNoChoice(mixed $kept): void
    {
        $this->session->set(SessionActiveChoice::KEY, $kept);

        self::assertNull($this->active->current(Stage::member('ann')));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideBrokenChoices(): iterable
    {
        yield 'text' => ['acme'];
        yield 'no member' => [['organization' => 'acme']];
        yield 'no organization' => [['member' => 'ann']];
        yield 'an address as the member' => [['member' => 'ann@example.org', 'organization' => 'acme']];
    }

    public function testAChoiceKeptWithoutARoleIsEveryRole(): void
    {
        $this->session->set(SessionActiveChoice::KEY, ['member' => 'bob', 'organization' => $this->acme->id->value]);

        self::assertSame(['admin'], $this->active->current(Stage::member('bob'))?->roles);
    }

    public function testReadingStartsNoSession(): void
    {
        self::assertNull($this->active->current(Stage::member('ann')));
        $this->active->clear();
        self::assertFalse($this->session->isStarted());

        $this->request->cookies->set($this->session->getName(), 'kept');
        self::assertNull($this->active->current(Stage::member('ann')));
        self::assertTrue($this->session->isStarted());
    }

    public function testWithoutASessionThereIsNoActiveOrganization(): void
    {
        foreach ([new RequestStack(), new RequestStack([new Request()])] as $requests) {
            $active = new ActiveOrganization($this->stage->store, $this->stage->access, new SessionActiveChoice($requests));
            self::assertNull($active->current(Stage::member('ann')));

            try {
                $active->choose($this->acme->id, Stage::member('ann'));
                self::fail('A choice was kept without a session.');
            } catch (SessionNotFoundException) {
            }
        }
    }
}
