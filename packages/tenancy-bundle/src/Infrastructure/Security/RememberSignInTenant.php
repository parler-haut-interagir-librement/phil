<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Security;

use Phil\TenancyBundle\Application\TenantContext;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\SecurityBundle\Security\FirewallConfig;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Remembers, in the application's session, the tenant an account signed in on — the tenant the login request acted
 * in, or none; for a "remember me" cookie, the tenant the cookie was given on — and forgets it on logout, so that {@see TenantScopedUserProvider} can tell the tenant of the session
 * from the tenant of a later request.
 *
 * Each firewall context keeps its own, as it keeps its own token: one session can hold an account of the
 * administration signed in on a tenant and a customer signed in on another. A stateless firewall keeps none.
 */
final readonly class RememberSignInTenant
{
    /**
     * Followed by the context of the firewall. The value is the tenant's reference, or false for a login in no tenant.
     */
    public const string SESSION_KEY_PREFIX = '_phil_tenancy.signed_in_on.';

    /**
     * @param ContainerInterface $firewalls the {@see FirewallConfig} of each firewall, by its name
     */
    public function __construct(
        private TenantContext $context,
        private ContainerInterface $firewalls,
        private Security $security,
    ) {
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        // Not the firewall of the request: `Security::login()` may sign in on another one.
        $firewall = $this->firewalls->has($event->getFirewallName()) ? $this->firewalls->get($event->getFirewallName()) : null;
        $context = $firewall instanceof FirewallConfig ? $this->sessionContext($firewall) : null;

        if (null !== $context && $event->getRequest()->hasSession()) {
            $event->getRequest()->getSession()->set(self::SESSION_KEY_PREFIX.$context, $this->signedInOn($event));
        }
    }

    public function onLogout(LogoutEvent $event): void
    {
        $request = $event->getRequest();
        $firewall = $this->security->getFirewallConfig($request);
        $context = $firewall instanceof FirewallConfig ? $this->sessionContext($firewall) : null;

        if (null !== $context && $request->hasSession()) {
            $request->getSession()->remove(self::SESSION_KEY_PREFIX.$context);
        }
    }

    /**
     * The tenant of the login or, for a login by a "remember me" cookie, the one the cookie was given on: the tenant
     * visited may share its accounts with others, which the first login does not reach.
     */
    private function signedInOn(LoginSuccessEvent $event): string|false
    {
        $origin = $event->getAuthenticatedToken() instanceof RememberMeToken ? $event->getRequest()->attributes->get(TenantRememberMeHandler::ORIGIN_ATTRIBUTE_PREFIX.$event->getFirewallName()) : null;

        return \is_string($origin) || false === $origin ? $origin : $this->context->current()->value ?? false;
    }

    private function sessionContext(FirewallConfig $firewall): ?string
    {
        return $firewall->isStateless() ? null : $firewall->getContext();
    }
}
