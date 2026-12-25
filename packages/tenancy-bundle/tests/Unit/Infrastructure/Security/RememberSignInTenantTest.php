<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Security;

use Closure;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Security\RememberSignInTenant;
use Phil\TenancyBundle\Infrastructure\Security\TenantRememberMeHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

#[CoversClass(RememberSignInTenant::class)]
final class RememberSignInTenantTest extends TestCase
{
    public function testALoginIsRememberedUnderTheContextOfItsFirewall(): void
    {
        $request = $this->requestWithSession();

        // The firewall that signs in, as `Security::login()` may name it, not the one of the request.
        $this->listener('rose', 'main')->onLoginSuccess($this->login($request, 'admin'));
        $this->listener('tavern', 'main')->onLoginSuccess($this->login($request, 'main'));

        self::assertSame([
            RememberSignInTenant::SESSION_KEY_PREFIX.'back_office' => 'rose',
            RememberSignInTenant::SESSION_KEY_PREFIX.'main' => 'tavern',
        ], $request->getSession()->all());
    }

    public function testALoginInNoTenantReplacesTheTenantOfAnEarlierLogin(): void
    {
        $request = $this->requestWithSession();
        $request->getSession()->set(RememberSignInTenant::SESSION_KEY_PREFIX.'main', 'rose');

        $this->listener(null, 'main')->onLoginSuccess($this->login($request, 'main'));

        self::assertFalse($request->getSession()->get(RememberSignInTenant::SESSION_KEY_PREFIX.'main'));
    }

    /**
     * An account a cookie brought back signed in where the cookie was given, not on the shop it is taken on.
     */
    public function testALoginByACookieIsRememberedOnTheTenantOfTheCookie(): void
    {
        $user = new InMemoryUser('ana', null);

        foreach (['rose', false] as $origin) {
            $request = $this->requestWithSession();
            $request->attributes->set(TenantRememberMeHandler::ORIGIN_ATTRIBUTE_PREFIX.'main', $origin);
            $listener = $this->listener('general', 'main');

            $listener->onLoginSuccess($this->login($request, 'main', new RememberMeToken($user, 'main')));
            self::assertSame($origin, $request->getSession()->get(RememberSignInTenant::SESSION_KEY_PREFIX.'main'));

            $listener->onLoginSuccess($this->login($request, 'admin', new RememberMeToken($user, 'admin')));
            self::assertSame('general', $request->getSession()->get(RememberSignInTenant::SESSION_KEY_PREFIX.'back_office'), 'the cookie of another firewall says nothing of this one');

            $listener->onLoginSuccess($this->login($request, 'main'));
            self::assertSame('general', $request->getSession()->get(RememberSignInTenant::SESSION_KEY_PREFIX.'main'), 'another login of the same request is its own');
        }
    }

    public function testAStatelessOrUnknownFirewallRemembersAndForgetsNothing(): void
    {
        $request = $this->requestWithSession();
        $request->getSession()->set(RememberSignInTenant::SESSION_KEY_PREFIX.'main', 'rose');

        foreach (['api', 'unknown'] as $firewall) {
            $listener = $this->listener('tavern', $firewall);
            $listener->onLoginSuccess($this->login($request, $firewall));
            $listener->onLogout(new LogoutEvent($request, new NullToken()));
        }

        self::assertSame([RememberSignInTenant::SESSION_KEY_PREFIX.'main' => 'rose'], $request->getSession()->all());
    }

    public function testALogoutForgetsTheTenantOfItsContextAlone(): void
    {
        $request = $this->requestWithSession();
        $request->getSession()->set(RememberSignInTenant::SESSION_KEY_PREFIX.'main', 'tavern');
        $request->getSession()->set(RememberSignInTenant::SESSION_KEY_PREFIX.'back_office', 'rose');

        $this->listener(null, 'admin')->onLogout(new LogoutEvent($request, new NullToken()));

        self::assertSame([RememberSignInTenant::SESSION_KEY_PREFIX.'main' => 'tavern'], $request->getSession()->all());
    }

    public function testARequestWithoutASessionIsLeftAlone(): void
    {
        $request = Request::create('/');
        $listener = $this->listener('rose', 'main');

        $listener->onLoginSuccess($this->login($request, 'main'));
        $listener->onLogout(new LogoutEvent($request, new NullToken()));

        self::assertFalse($request->hasSession());
    }

    /**
     * @param string $current the firewall of the request
     */
    private function listener(?string $tenant, string $current): RememberSignInTenant
    {
        $firewalls = [
            'main' => new FirewallConfig('main', 'checker', context: 'main'),
            'admin' => new FirewallConfig('admin', 'checker', context: 'back_office'),
            'api' => new FirewallConfig('api', 'checker', stateless: true, context: 'main'),
        ];
        $context = new TenantContext();

        if (null !== $tenant) {
            $context->enter(TenantId::fromString($tenant));
        }

        $security = self::createStub(Security::class);
        $security->method('getFirewallConfig')->willReturn($firewalls[$current] ?? null);

        return new RememberSignInTenant($context, new ServiceLocator(array_map(static fn (FirewallConfig $firewall): Closure => static fn (): FirewallConfig => $firewall, $firewalls)), $security);
    }

    private function requestWithSession(): Request
    {
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    private function login(Request $request, string $firewall, TokenInterface $token = new NullToken()): LoginSuccessEvent
    {
        $user = new InMemoryUser('ana', null);
        $passport = new SelfValidatingPassport(new UserBadge('ana', static fn (): InMemoryUser => $user));

        return new LoginSuccessEvent(self::createStub(AuthenticatorInterface::class), $passport, $token, $request, null, $firewall);
    }
}
