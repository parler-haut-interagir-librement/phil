<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Infrastructure;

use Phil\ContentAccess\Exception\InvalidViewer;
use Phil\ContentAccessBundle\Infrastructure\Security\TokenViewers;
use Phil\ContentAccessBundle\Tests\Fixtures\SubjectUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

#[CoversClass(TokenViewers::class)]
final class TokenViewersTest extends TestCase
{
    public function testWithoutSecurityTheViewerIsAnonymous(): void
    {
        $viewer = new TokenViewers()->current();

        self::assertNull($viewer->id);
        self::assertNull($viewer->ip);
    }

    public function testWithoutATokenTheViewerIsAnonymousAtTheClientAddress(): void
    {
        $viewer = new TokenViewers(new TokenStorage(), $this->requests('203.0.113.7'))->current();

        self::assertFalse($viewer->isSignedIn());
        self::assertSame('203.0.113.7', $viewer->ip);
    }

    public function testATokenWithoutUserIsAnAnonymousVisitor(): void
    {
        $viewer = new TokenViewers(null, $this->requests('203.0.113.7'))->of(new NullToken());

        self::assertFalse($viewer->isSignedIn());
        self::assertSame('203.0.113.7', $viewer->ip);
    }

    public function testTheAddressIsTheMainRequests(): void
    {
        $requests = $this->requests('203.0.113.7');
        $requests->push(Request::create('/fragment', server: ['REMOTE_ADDR' => '198.51.100.1']));

        self::assertSame('203.0.113.7', new TokenViewers(null, $requests)->current()->ip);
    }

    public function testTheUserOfTheTokenIsAMemberByTheirIdentifierAndRoles(): void
    {
        $tokens = new TokenStorage();
        $tokens->setToken($this->token(new InMemoryUser('ada', null, ['ROLE_USER', 'ROLE_EDITOR'])));

        $viewer = new TokenViewers($tokens, $this->requests('2001:db8::1'))->current();

        self::assertSame('ada', $viewer->id);
        self::assertSame(['ROLE_USER', 'ROLE_EDITOR'], $viewer->roles);
        self::assertNull($viewer->verifiedEmailDomain);
        self::assertSame('2001:db8::1', $viewer->ip);
    }

    public function testAnAccessSubjectGivesItsIdentifierAndVerifiedDomain(): void
    {
        $viewer = new TokenViewers()->of($this->token(new SubjectUser('ada@library.example', 'u-42', 'Library.Example')));

        self::assertSame('u-42', $viewer->id);
        self::assertSame('library.example', $viewer->verifiedEmailDomain);
        self::assertSame(['ROLE_USER'], $viewer->roles);
    }

    public function testAnAccessSubjectWithoutVerifiedDomainHasNone(): void
    {
        self::assertNull(new TokenViewers()->of($this->token(new SubjectUser('ada@library.example', 'u-42', null)))->verifiedEmailDomain);
    }

    public function testAnInvalidIdentifierIsRefused(): void
    {
        $this->expectException(InvalidViewer::class);

        new TokenViewers()->of($this->token(new SubjectUser('ada', "u\n42", null)));
    }

    public function testTheRolesReachedThroughTheHierarchyCount(): void
    {
        $hierarchy = new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_EDITOR', 'ROLE_USER'], 'ROLE_EDITOR' => ['ROLE_USER']]);

        $viewer = new TokenViewers(null, null, $hierarchy)->of($this->token(new InMemoryUser('ada', null, ['ROLE_ADMIN'])));

        self::assertSame(['ROLE_ADMIN', 'ROLE_EDITOR', 'ROLE_USER'], $viewer->roles);
    }

    public function testRolesThatAreNotIdentifiersAreLeftOut(): void
    {
        $viewer = new TokenViewers()->of($this->token(new InMemoryUser('ada', null, ['ROLE USER', 'ROLE_EDITOR', 'ROLE_É', '_ROLE'])));

        self::assertSame(['ROLE_EDITOR'], $viewer->roles);
    }

    public function testOnlyTheFirstHundredRolesAreKept(): void
    {
        $roles = array_map(static fn (int $n): string => 'ROLE_'.$n, range(1, 101));

        $viewer = new TokenViewers()->of($this->token(new InMemoryUser('ada', null, $roles)));

        self::assertCount(100, $viewer->roles);
        self::assertSame('ROLE_100', $viewer->roles[99]);
    }

    public function testInvalidRolesDoNotCountTowardsTheHundred(): void
    {
        $roles = ['ROLE X', ...array_map(static fn (int $n): string => 'ROLE_'.$n, range(1, 100))];

        $viewer = new TokenViewers()->of($this->token(new InMemoryUser('ada', null, $roles)));

        self::assertCount(100, $viewer->roles);
        self::assertSame('ROLE_1', $viewer->roles[0]);
    }

    public function testWithoutMainRequestTheViewerHasNoAddress(): void
    {
        $viewer = new TokenViewers(null, new RequestStack())->of($this->token(new InMemoryUser('ada', null, ['ROLE_USER'])));

        self::assertSame('ada', $viewer->id);
        self::assertNull($viewer->ip);
    }

    public function testARoleMetTwiceCountsOnceTowardsTheHundred(): void
    {
        $roles = [...array_fill(0, 100, 'ROLE_A'), 'ROLE_B'];

        $viewer = new TokenViewers()->of(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main', $roles));

        self::assertSame(['ROLE_A', 'ROLE_B'], $viewer->roles);
    }

    private function token(UserInterface $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function requests(string $ip): RequestStack
    {
        return new RequestStack([Request::create('/', server: ['REMOTE_ADDR' => $ip])]);
    }
}
