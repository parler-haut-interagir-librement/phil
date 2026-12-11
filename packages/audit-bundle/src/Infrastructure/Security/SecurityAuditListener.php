<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Security;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\AuditActor;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;

/**
 * The events of the Security component, recorded in one segment: `security.login`, `security.login_failure`,
 * `security.logout`, `security.switch_user` and `security.switch_user_exit`. An account is named by its `AuditActor`
 * identifier only: a failed login names nobody, since the identifier typed is often an e-mail address, and records the
 * firewall, the authenticator and the generic message key of the failure.
 */
final readonly class SecurityAuditListener
{
    /**
     * The subject type of the account another one switches to.
     */
    public const string ACCOUNT = 'account';

    public function __construct(
        private AuditTrail $trail,
        private string $segment,
    ) {
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $this->trail->record($this->segment, [
            'firewall' => $event->getFirewallName(),
            'authenticator' => $event->getAuthenticator()::class,
        ], Facts::of('security.login', $this->actor($event->getAuthenticatedToken())));
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $this->trail->record($this->segment, [
            'firewall' => $event->getFirewallName(),
            'authenticator' => $event->getAuthenticator()::class,
            'reason' => $event->getException()->getMessageKey(),
        ], Facts::of('security.login_failure'));
    }

    public function onLogout(LogoutEvent $event): void
    {
        $this->trail->record($this->segment, [], Facts::of('security.logout', $this->actor($event->getToken())));
    }

    /**
     * A switch names the impersonator as actor and the account taken as subject; an exit names the account given back.
     */
    public function onSwitchUser(SwitchUserEvent $event): void
    {
        $token = $event->getToken();
        $target = $event->getTargetUser();
        $subject = $target instanceof AuditActor ? Subject::of(self::ACCOUNT, $target->auditActorId()) : null;

        if ($token instanceof SwitchUserToken) {
            $this->trail->record($this->segment, [], Facts::of('security.switch_user', $this->actor($token->getOriginalToken()), $subject));

            return;
        }

        $this->trail->record($this->segment, [], Facts::of('security.switch_user_exit', $this->actor($token), $subject));
    }

    private function actor(?TokenInterface $token): ?string
    {
        $user = $token?->getUser();

        return $user instanceof AuditActor ? $user->auditActorId() : null;
    }
}
